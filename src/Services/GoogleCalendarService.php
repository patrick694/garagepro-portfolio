<?php

declare(strict_types=1);

namespace GaragePro\Services;

use Google\Client as GoogleClient;
use Google\Service\Calendar as GoogleCalendar;
use Google\Service\Calendar\Event as GoogleEvent;
use Google\Service\Calendar\EventDateTime;
use GaragePro\Config\Config;
use GaragePro\Utils\Crypto;
use GaragePro\Core\Database;
use GaragePro\Core\Service;

/**
 * GoogleCalendarService — handles OAuth2 and calendar sync
 *
 * Google Cloud Project: your-google-project (000000000000)
 *
 * Workflow:
 * 1. User clicks "Koppel Google Agenda" → redirected to Google OAuth2
 * 2. Google redirects back with auth code → we exchange for tokens
 * 3. Tokens stored in DB (google_calendar_tokens)
 * 4. Planning items synced to Google Calendar
 */
class GoogleCalendarService extends Service
{
    private GoogleClient $client;
    private string $redirectUri;

    public function __construct()
    {
        parent::__construct();

        $config = Config::getInstance();

        $this->client = new GoogleClient();
        $this->client->setClientId($config->get('google.client_id', ''));
        $this->client->setClientSecret($config->get('google.client_secret', ''));
        $this->client->setApplicationName($config->get('google.application_name', 'GaragePro Werkplaatsplanning'));
        // Minimale scopes: alleen events op de eigen agenda lezen/
        // schrijven (geen volledige Calendar-scope met agenda-beheer)
        // + mail versturen. Geen include-granted-scopes: eerder
        // verleende bredere scopes worden niet stil meegenomen.
        $this->client->addScope(GoogleCalendar::CALENDAR_EVENTS);
        $this->client->addScope(\Google\Service\Gmail::GMAIL_SEND);
        $this->client->setAccessType('offline');        // Gets refresh_token
        $this->client->setPrompt('consent');            // Force consent to get refresh_token
        $this->client->setIncludeGrantedScopes(false);

        // Redirect URI — the frontend page that handles the callback
        $this->redirectUri = $config->get('google.redirect_uri');
        $this->client->setRedirectUri($this->redirectUri);
    }

    /**
     * Generate the OAuth2 authorization URL. De state-nonce wordt
     * server-side opgeslagen (alleen de hash), gebonden aan de
     * gebruiker én aan een browser-cookie (binder) die alleen de
     * browser heeft die de koppeling startte. Zo kan een aanvaller
     * geen eigen Google-account aan een slachtoffer-account koppelen
     * (login-CSRF / account-linking CSRF): de callback eist dezelfde
     * cookie en consumeert de nonce eenmalig.
     */
    public function getAuthUrl(int $userId, string $binder): string
    {
        \GaragePro\Config\DemoMode::assertNotDemo('Google-integratie');
        $nonce = bin2hex(random_bytes(32));
        // Verlopen/gebruikte states van deze gebruiker opruimen en
        // eerdere open pogingen intrekken: alleen de nieuwste telt.
        Database::execute(
            'DELETE FROM google_oauth_states
              WHERE user_id = ? AND (used_at IS NOT NULL OR expires_at <= NOW())',
            [$userId]
        );
        Database::execute(
            'UPDATE google_oauth_states SET used_at = NOW()
              WHERE user_id = ? AND used_at IS NULL',
            [$userId]
        );
        Database::execute(
            'INSERT INTO google_oauth_states
                (nonce_hash, binder_hash, user_id, expires_at)
             VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 10 MINUTE))',
            [hash('sha256', $nonce), hash('sha256', $binder), $userId]
        );
        $stateData = (string) json_encode([
            'user_id' => $userId,
            'nonce' => $nonce,
            'ts' => time(),
        ]);
        $jwtSecret = \GaragePro\Config\Config::getInstance()->get('jwt.secret');
        $hmac = hash_hmac('sha256', $stateData, $jwtSecret);
        $state = base64_encode($stateData) . '.' . $hmac;

        $this->client->setState($state);
        return $this->client->createAuthUrl();
    }

    /**
     * Pure payload-controle (testbaar): user_id + nonce aanwezig en
     * timestamp binnen [nu-600, nu+60]. Een toekomstige ts werd
     * vroeger geaccepteerd (negatieve leeftijd <= 600).
     *
     * @param array<string, mixed> $decoded
     */
    public static function statePayloadValid(array $decoded, int $now): bool
    {
        if (empty($decoded['user_id']) || empty($decoded['nonce']) || !isset($decoded['ts'])) {
            return false;
        }
        $age = $now - (int) $decoded['ts'];
        return $age >= -60 && $age <= 600;
    }

    /**
     * Verifieer én consumeer de state eenmalig: HMAC + payload +
     * server-side nonce die nog ongebruikt en onverlopen is en aan
     * dezelfde browser-binder hangt. De UPDATE is atomair, dus
     * hergebruik (ook parallel) faalt altijd.
     */
    public function consumeState(string $state, string $binder): ?int
    {
        $parts = explode('.', $state, 2);
        if (count($parts) !== 2 || $binder === '') {
            return null;
        }
        [$encodedData, $hmac] = $parts;
        $data = base64_decode($encodedData, true);
        if ($data === false) {
            return null;
        }
        $jwtSecret = \GaragePro\Config\Config::getInstance()->get('jwt.secret');
        if (!hash_equals(hash_hmac('sha256', $data, $jwtSecret), $hmac)) {
            return null;
        }
        $decoded = json_decode($data, true);
        if (!is_array($decoded) || !self::statePayloadValid($decoded, time())) {
            return null;
        }
        $claim = Database::execute(
            'UPDATE google_oauth_states SET used_at = NOW()
              WHERE nonce_hash = ? AND binder_hash = ? AND user_id = ?
                AND used_at IS NULL AND expires_at > NOW()',
            [
                hash('sha256', (string) $decoded['nonce']),
                hash('sha256', $binder),
                (int) $decoded['user_id'],
            ]
        );
        if ($claim->rowCount() === 0) {
            return null;
        }
        return (int) $decoded['user_id'];
    }

    /**
     * Exchange authorization code for tokens and store them
     */
    public function handleCallback(string $code, int $userId): bool
    {
        \GaragePro\Config\DemoMode::assertNotDemo('Google-integratie');
        try {
            $token = $this->client->fetchAccessTokenWithAuthCode($code);

            if (isset($token['error'])) {
                $this->logError('Google OAuth error: ' . ($token['error_description'] ?? $token['error']));
                return false;
            }

            return $this->saveTokens($userId, $token);
        } catch (\Exception $e) {
            $this->logError('Google OAuth callback failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Save OAuth tokens to database
     */
    private function saveTokens(int $userId, array $token): bool
    {
        $expiresAt = date('Y-m-d H:i:s', time() + ($token['expires_in'] ?? 3600));

        $sql = "INSERT INTO google_calendar_tokens
                (user_id, access_token, refresh_token, token_type, expires_at, scope)
                VALUES (?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    access_token = VALUES(access_token),
                    refresh_token = COALESCE(VALUES(refresh_token), refresh_token),
                    token_type = VALUES(token_type),
                    expires_at = VALUES(expires_at),
                    scope = VALUES(scope),
                    updated_at = NOW()";

        Database::execute($sql, [
            $userId,
            Crypto::encrypt($token['access_token']),
            Crypto::encrypt($token['refresh_token'] ?? ''),
            $token['token_type'] ?? 'Bearer',
            $expiresAt,
            $token['scope'] ?? '',
        ]);

        $this->logInfo("Google Calendar tokens saved for user {$userId}");
        return true;
    }

    /**
     * Load tokens from DB and configure the client
     */
    private function loadTokens(int $userId): bool
    {
        $row = Database::fetchOne(
            "SELECT * FROM google_calendar_tokens WHERE user_id = ?",
            [$userId]
        );

        if (!$row) {
            return false;
        }
        $row['access_token'] = Crypto::decrypt($row['access_token']);
        $row['refresh_token'] = Crypto::decrypt($row['refresh_token']);

        $this->client->setAccessToken([
            'access_token'  => $row['access_token'],
            'refresh_token' => $row['refresh_token'],
            'token_type'    => $row['token_type'],
            'expires_in'    => max(0, strtotime($row['expires_at']) - time()),
            'created'       => strtotime($row['created_at']),
        ]);

        // Refresh if expired
        if ($this->client->isAccessTokenExpired()) {
            if (empty($row['refresh_token'])) {
                $this->logError("No refresh token for user {$userId} — re-auth needed");
                return false;
            }

            $newToken = $this->client->fetchAccessTokenWithRefreshToken($row['refresh_token']);
            if (isset($newToken['error'])) {
                $this->logError('Token refresh failed: ' . ($newToken['error_description'] ?? $newToken['error']));
                // Delete invalid tokens
                Database::execute("DELETE FROM google_calendar_tokens WHERE user_id = ?", [$userId]);
                return false;
            }

            $this->saveTokens($userId, array_merge($newToken, ['refresh_token' => $row['refresh_token']]));
        }

        return true;
    }

    /**
     * Check if user has valid Google Calendar connection
     */
    public function isConnected(int $userId): bool
    {
        return $this->loadTokens($userId);
    }

    /**
     * Disconnect Google Calendar (revoke + delete tokens)
     */
    public function disconnect(int $userId): bool
    {
        \GaragePro\Config\DemoMode::assertNotDemo('Google-integratie');
        try {
            if ($this->loadTokens($userId)) {
                $this->client->revokeToken();
            }
        } catch (\Exception $e) {
            // Ignore revoke errors — token may already be invalid
            $this->logWarning('Token revoke failed: ' . $e->getMessage());
        }

        Database::execute("DELETE FROM google_calendar_tokens WHERE user_id = ?", [$userId]);

        // Clear google_event_id from planning items
        Database::execute(
            "UPDATE planning_items SET google_event_id = NULL, google_synced_at = NULL"
        );

        $this->logInfo("Google Calendar disconnected for user {$userId}");
        return true;
    }

    /**
     * Get Google Calendar service instance
     */
    private function getCalendarService(int $userId): ?GoogleCalendar
    {
        if (!$this->loadTokens($userId)) {
            return null;
        }
        return new GoogleCalendar($this->client);
    }

    /**
     * Sync a single planning item to Google Calendar
     */
    public function syncPlanningItem(int $userId, array $item): ?string
    {
        \GaragePro\Config\DemoMode::assertNotDemo('Google-integratie');
        $calendar = $this->getCalendarService($userId);
        if (!$calendar) {
            return null;
        }

        try {
            $event = $this->buildEvent($item);

            // Check if already synced (update) or new (create)
            if (!empty($item['google_event_id'])) {
                try {
                    $calendar->events->update('primary', $item['google_event_id'], $event);
                    $eventId = $item['google_event_id'];
                    $this->logInfo("Updated Google event {$eventId}");
                } catch (\Google\Service\Exception $e) {
                    if ($e->getCode() === 404) {
                        // Event deleted from Google — create new
                        $created = $calendar->events->insert('primary', $event);
                        $eventId = $created->getId();
                        $this->logInfo("Re-created Google event {$eventId}");
                    } else {
                        throw $e;
                    }
                }
            } else {
                $created = $calendar->events->insert('primary', $event);
                $eventId = $created->getId();
                $this->logInfo("Created Google event {$eventId}");
            }

            // Store the google_event_id back
            Database::execute(
                "UPDATE planning_items SET google_event_id = ?, google_synced_at = NOW() WHERE id = ?",
                [$eventId, $item['id']]
            );

            return $eventId;
        } catch (\Exception $e) {
            $this->logError('Sync planning item failed: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Delete a Google Calendar event
     */
    public function deletePlanningItem(int $userId, string $googleEventId): bool
    {
        \GaragePro\Config\DemoMode::assertNotDemo('Google-integratie');
        $calendar = $this->getCalendarService($userId);
        if (!$calendar) {
            return false;
        }

        try {
            $calendar->events->delete('primary', $googleEventId);
            $this->logInfo("Deleted Google event {$googleEventId}");
            return true;
        } catch (\Google\Service\Exception $e) {
            if ($e->getCode() === 404) {
                // Already deleted — fine
                return true;
            }
            $this->logError('Delete Google event failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Sync ALL planning items to Google Calendar
     */
    public function syncAll(int $userId): array
    {
        \GaragePro\Config\DemoMode::assertNotDemo('Google-integratie');
        $calendar = $this->getCalendarService($userId);
        if (!$calendar) {
            return ['success' => false, 'error' => 'Niet verbonden met Google Agenda'];
        }

        $items = Database::fetchAll("SELECT * FROM planning_items ORDER BY date ASC");

        $synced = 0;
        $failed = 0;
        $total = count($items);

        foreach ($items as $item) {
            $result = $this->syncPlanningItem($userId, $item);
            if ($result) {
                $synced++;
            } else {
                $failed++;
            }
        }

        $this->logInfo("Bulk sync complete: {$synced}/{$total} synced, {$failed} failed");

        return [
            'success' => true,
            'synced'  => $synced,
            'failed'  => $failed,
            'total'   => $total,
        ];
    }

    /**
     * Build a Google Calendar Event from a planning item
     */
    private function buildEvent(array $item): GoogleEvent
    {
        $event = new GoogleEvent();

        // Title: use werkorder nummer if available
        $title = $item['title'] ?? 'GaragePro taak';
        if (!empty($item['employee_name'])) {
            $title .= ' — ' . $item['employee_name'];
        }
        $event->setSummary($title);

        // Description
        $desc = $item['description'] ?? '';
        if (!empty($item['workorder_id'])) {
            $desc .= "\n\nWerkorder ID: " . $item['workorder_id'];
        }
        $desc .= "\n\nStatus: " . ($item['status'] ?? 'gepland');
        $desc .= "\n\n— Gesynct vanuit GaragePro";
        $event->setDescription(trim($desc));

        // Date + time
        $date = $item['date'] ?? date('Y-m-d');
        $startTime = $item['start_time'] ?? '08:00:00';
        $endTime = $item['end_time'] ?? '17:00:00';

        // Normalize time format (handle both HH:MM and HH:MM:SS)
        if (strlen($startTime) === 5) {
            $startTime .= ':00';
        }
        if (strlen($endTime) === 5) {
            $endTime .= ':00';
        }

        $start = new EventDateTime();
        $start->setDateTime("{$date}T{$startTime}");
        $start->setTimeZone('Europe/Brussels');
        $event->setStart($start);

        $end = new EventDateTime();
        $end->setDateTime("{$date}T{$endTime}");
        $end->setTimeZone('Europe/Brussels');
        $event->setEnd($end);

        // Color — map hex to Google Calendar colorId (1-11)
        $colorMap = [
            '#3B82F6' => '9',  // Blueberry (blue)
            '#10B981' => '10', // Basil (green)
            '#F59E0B' => '5',  // Banana (yellow)
            '#EF4444' => '11', // Tomato (red)
            '#8B5CF6' => '3',  // Grape (purple)
            '#EC4899' => '4',  // Flamingo (pink)
        ];
        $color = $item['color'] ?? '#3B82F6';
        if (isset($colorMap[$color])) {
            $event->setColorId($colorMap[$color]);
        }

        // Source — link back to GaragePro
        $event->setSource(new \Google\Service\Calendar\EventSource([
            'title' => 'GaragePro',
            'url'   => 'https://garagepro.local/garagepro/',
        ]));

        return $event;
    }

    /**
     * Import events FROM Google Calendar into planning_items
     * (optional: pull events that don't have a GaragePro source)
     */
    public function importFromGoogle(int $userId, string $dateFrom, string $dateTo): array
    {
        \GaragePro\Config\DemoMode::assertNotDemo('Google-integratie');
        $calendar = $this->getCalendarService($userId);
        if (!$calendar) {
            return ['success' => false, 'error' => 'Niet verbonden met Google Agenda'];
        }

        try {
            $events = $calendar->events->listEvents('primary', [
                'timeMin'      => $dateFrom . 'T00:00:00+01:00',
                'timeMax'      => $dateTo . 'T23:59:59+01:00',
                'singleEvents' => true,
                'orderBy'      => 'startTime',
                'maxResults'   => 250,
            ]);

            $imported = 0;
            foreach ($events->getItems() as $event) {
                $googleEventId = $event->getId();

                // Skip if already linked
                $existing = Database::fetchOne(
                    "SELECT id FROM planning_items WHERE google_event_id = ?",
                    [$googleEventId]
                );
                if ($existing) {
                    continue;
                }

                // Skip if it came from GaragePro (has our source)
                $source = $event->getSource();
                if ($source && str_contains($source->getUrl() ?? '', 'garagepro')) {
                    continue;
                }

                // Extract date/time
                $start = $event->getStart();
                $end = $event->getEnd();

                $date = $start->getDate(); // All-day event
                $startTime = '08:00:00';
                $endTime = '17:00:00';

                if ($start->getDateTime()) {
                    $dt = new \DateTime($start->getDateTime());
                    $date = $dt->format('Y-m-d');
                    $startTime = $dt->format('H:i:s');
                }
                if ($end->getDateTime()) {
                    $dt = new \DateTime($end->getDateTime());
                    $endTime = $dt->format('H:i:s');
                }

                // Insert as planning item
                Database::execute(
                    "INSERT INTO planning_items
                    (employee_id, employee_name, title, description, date, start_time, end_time, color, status, google_event_id, google_synced_at, created_at, updated_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW(), NOW())",
                    [
                        2, // Jordy's employee_id
                        'Jordy Van Isterdael',
                        $event->getSummary() ?? 'Google Agenda afspraak',
                        $event->getDescription() ?? '',
                        $date,
                        $startTime,
                        $endTime,
                        '#3B82F6',
                        'gepland',
                        $googleEventId,
                    ]
                );
                $imported++;
            }

            return [
                'success'  => true,
                'imported' => $imported,
                'total'    => count($events->getItems()),
            ];
        } catch (\Exception $e) {
            $this->logError('Import from Google failed: ' . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
}
