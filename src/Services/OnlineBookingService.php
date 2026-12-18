<?php

declare(strict_types=1);

namespace GaragePro\Services;

use PDO;

/**
 * OnlineBookingService — publiek online boeken (v41).
 *
 * Slots: openingsuren uit company_settings (booking_open_time,
 * booking_close_time, booking_slot_minutes, booking_capacity_per_slot,
 * booking_enabled; defaults 08:00–17:00, 60 min, capaciteit 2).
 * Zondag gesloten. Bezetting = planning_items (niet geannuleerd,
 * overlappend) + online_bookings (pending/confirmed) in het slot;
 * een slot is vol zodra bezetting >= capaciteit.
 *
 * Boeking aanmaken gebeurt onder een named lock per slot
 * (MySQL GET_LOCK; SQLite: BEGIN IMMEDIATE) zodat twee gelijktijdige
 * boekingen de capaciteit nooit overschrijden. Status start als
 * 'pending': de garage bevestigt of weigert via de staff-API.
 */
class OnlineBookingService
{
    /** @var string[] */
    public const FIELDS = [
        'date', 'start', 'name', 'email', 'phone', 'license_plate',
        'service', 'notes', 'website',
    ];
    /** @var string[] */
    public const STATUSES = ['pending', 'confirmed', 'rejected', 'cancelled'];
    public const MAX_DAYS_AHEAD = 90;

    public function __construct(private PDO $db)
    {
    }

    /**
     * Booking-instellingen met veilige defaults (kolommen bestaan
     * vanaf v41; ontbrekende waarden vallen terug op defaults).
     *
     * @param array<string, mixed> $company
     * @return array{enabled: bool, open: string, close: string, slot_minutes: int, capacity: int}
     */
    public static function settings(array $company): array
    {
        $open = self::validTime((string) ($company['booking_open_time'] ?? '')) ?? '08:00';
        $close = self::validTime((string) ($company['booking_close_time'] ?? '')) ?? '17:00';
        if ($close <= $open) {
            $open = '08:00';
            $close = '17:00';
        }
        // Zelfde grenzen als SettingsController::validatePayload:
        // wat de admin opslaat, moet hier ook echt gelden.
        $slotMinutes = (int) ($company['booking_slot_minutes'] ?? 60);
        if ($slotMinutes < 15 || $slotMinutes > 480) {
            $slotMinutes = 60;
        }
        $capacity = (int) ($company['booking_capacity_per_slot'] ?? 2);
        $capacity = max(1, min($capacity, 50));
        $enabled = !isset($company['booking_enabled']) || (bool) $company['booking_enabled'];
        return [
            'enabled' => $enabled,
            'open' => $open,
            'close' => $close,
            'slot_minutes' => $slotMinutes,
            'capacity' => $capacity,
        ];
    }

    /**
     * Alle slots voor een datum (puur; bezetting wordt meegegeven).
     *
     * @param array{enabled: bool, open: string, close: string, slot_minutes: int, capacity: int} $settings
     * @param array<string, int> $occupancy start 'HH:MM' => bezette plaatsen
     * @return array<int, array{start: string, end: string, available: bool, remaining: int}>
     */
    public static function slotsForDate(string $date, array $settings, array $occupancy, ?string $today = null): array
    {
        if (!$settings['enabled'] || !self::isValidDate($date)) {
            return [];
        }
        $day = new \DateTimeImmutable($date);
        if ((int) $day->format('N') === 7) {
            return []; // zondag gesloten
        }
        $today ??= date('Y-m-d');
        if ($date < $today || $date > date('Y-m-d', (int) strtotime($today . ' +' . self::MAX_DAYS_AHEAD . ' days'))) {
            return [];
        }
        $slots = [];
        $cursor = self::toMinutes($settings['open']);
        $close = self::toMinutes($settings['close']);
        $nowMinutes = $date === $today ? (int) date('H') * 60 + (int) date('i') : -1;
        while ($cursor + $settings['slot_minutes'] <= $close) {
            $start = self::toTime($cursor);
            $end = self::toTime($cursor + $settings['slot_minutes']);
            $taken = (int) ($occupancy[$start] ?? 0);
            $remaining = max(0, $settings['capacity'] - $taken);
            $slots[] = [
                'start' => $start,
                'end' => $end,
                // Vandaag: alleen toekomstige slots boeken.
                'available' => $remaining > 0 && $cursor > $nowMinutes,
                'remaining' => $remaining,
            ];
            $cursor += $settings['slot_minutes'];
        }
        return $slots;
    }

    /**
     * Valideer een boekingsaanvraag (puur). Honeypot 'website'
     * moet leeg zijn; gevuld = spam (caller geeft generieke 422).
     *
     * @param array<string, mixed> $data
     * @return string[] NL-fouten; leeg = geldig
     */
    public static function validate(array $data, ?string $today = null): array
    {
        $errors = [];
        if (!empty($data['website'])) {
            $errors[] = 'Boeking kon niet verwerkt worden';
            return $errors;
        }
        $date = is_string($data['date'] ?? null) ? trim($data['date']) : '';
        $start = is_string($data['start'] ?? null) ? trim($data['start']) : '';
        $name = is_string($data['name'] ?? null) ? trim($data['name']) : '';
        $email = is_string($data['email'] ?? null) ? trim($data['email']) : '';
        $phone = is_string($data['phone'] ?? null) ? trim($data['phone']) : '';
        $plate = is_string($data['license_plate'] ?? null) ? trim($data['license_plate']) : '';
        $service = is_string($data['service'] ?? null) ? trim($data['service']) : '';
        $notes = is_string($data['notes'] ?? null) ? trim($data['notes']) : '';
        foreach (['date', 'start', 'name', 'email', 'phone', 'license_plate', 'service', 'notes'] as $field) {
            if (isset($data[$field]) && !is_string($data[$field])) {
                $errors[] = "Veld {$field} heeft een ongeldig type";
            }
        }
        $today ??= date('Y-m-d');
        if (!self::isValidDate($date)) {
            $errors[] = 'Datum is verplicht (JJJJ-MM-DD)';
        } elseif ($date < $today) {
            $errors[] = 'Datum mag niet in het verleden liggen';
        } elseif ($date > date('Y-m-d', (int) strtotime($today . ' +' . self::MAX_DAYS_AHEAD . ' days'))) {
            $errors[] = 'Datum ligt te ver in de toekomst (max ' . self::MAX_DAYS_AHEAD . ' dagen)';
        } elseif ((int) (new \DateTimeImmutable($date))->format('N') === 7) {
            $errors[] = 'De garage is op zondag gesloten';
        }
        if (self::validTime($start) === null) {
            $errors[] = 'Starttijd is verplicht (UU:MM)';
        }
        if ($name === '' || mb_strlen($name) > 120) {
            $errors[] = 'Naam is verplicht (max 120 tekens)';
        }
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 255) {
            $errors[] = 'Geldig e-mailadres is verplicht';
        }
        if ($phone === '' || preg_match('/^[+0-9][0-9\s\/().-]{5,24}$/', $phone) !== 1) {
            $errors[] = 'Geldig telefoonnummer is verplicht';
        }
        if ($plate === '' || mb_strlen($plate) > 15) {
            $errors[] = 'Nummerplaat is verplicht (max 15 tekens)';
        }
        if ($service === '' || mb_strlen($service) > 120) {
            $errors[] = 'Dienst/reden is verplicht (max 120 tekens)';
        }
        if (mb_strlen($notes) > 1000) {
            $errors[] = 'Opmerking mag maximaal 1000 tekens bevatten';
        }
        return $errors;
    }

    /**
     * Bezetting per slot-start voor een datum: planning + boekingen.
     *
     * @param array{enabled: bool, open: string, close: string, slot_minutes: int, capacity: int} $settings
     * @return array<string, int>
     */
    public function occupancy(string $date, array $settings): array
    {
        $occupancy = [];
        $slots = [];
        $cursor = self::toMinutes($settings['open']);
        $close = self::toMinutes($settings['close']);
        while ($cursor + $settings['slot_minutes'] <= $close) {
            $slots[] = [self::toTime($cursor), self::toTime($cursor + $settings['slot_minutes'])];
            $occupancy[self::toTime($cursor)] = 0;
            $cursor += $settings['slot_minutes'];
        }
        $count = static function (string $start, string $end) use (&$occupancy, $slots): void {
            foreach ($slots as [$slotStart, $slotEnd]) {
                if ($start < $slotEnd && $end > $slotStart) {
                    $occupancy[$slotStart]++;
                }
            }
        };
        try {
            $stmt = $this->db->prepare(
                "SELECT start_time, end_time FROM planning_items
                 WHERE date = ? AND status != 'geannuleerd'"
            );
            $stmt->execute([$date]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $start = self::validTime((string) ($row['start_time'] ?? '')) ?? '00:00';
                $end = self::validTime((string) ($row['end_time'] ?? '')) ?? '23:59';
                $count($start, $end);
            }
        } catch (\Throwable) {
            // planning_items ontbreekt (tests): alleen boekingen tellen.
        }
        $stmt = $this->db->prepare(
            "SELECT start_time, end_time FROM online_bookings
             WHERE booking_date = ? AND status IN ('pending', 'confirmed')"
        );
        $stmt->execute([$date]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $count((string) $row['start_time'], (string) $row['end_time']);
        }
        return $occupancy;
    }

    /**
     * Maak een boeking als het slot nog capaciteit heeft.
     * Atomair onder slot-lock; dubbele boeking van hetzelfde
     * e-mailadres+slot wordt ook geweigerd.
     *
     * @param array<string, mixed> $data gevalideerde aanvraag
     * @param array{enabled: bool, open: string, close: string, slot_minutes: int, capacity: int} $settings
     * @return array{status: string, booking_id: ?int, end: ?string}
     *         status: ok | full | duplicate | invalid_slot
     */
    public function create(array $data, array $settings, ?string $ip = null): array
    {
        $date = trim((string) $data['date']);
        $start = trim((string) $data['start']);
        $slots = self::slotsForDate($date, $settings, []);
        $slot = null;
        foreach ($slots as $candidate) {
            if ($candidate['start'] === $start) {
                $slot = $candidate;
                break;
            }
        }
        // available=false betekent hier: slot ligt vandaag al in het
        // verleden (bezetting is nog leeg meegegeven). Zonder deze
        // check kon een publiek verzoek een verstreken slot boeken.
        if ($slot === null || !$slot['available']) {
            return ['status' => 'invalid_slot', 'booking_id' => null, 'end' => null];
        }
        $end = $slot['end'];

        $isMysql = $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        $lockName = 'garagepro_booking_' . $date . '_' . str_replace(':', '', $start);
        if ($isMysql) {
            $lock = $this->db->prepare('SELECT GET_LOCK(?, 5)');
            $lock->execute([$lockName]);
            if ((int) $lock->fetchColumn() !== 1) {
                return ['status' => 'full', 'booking_id' => null, 'end' => null];
            }
        } else {
            $this->db->exec('BEGIN IMMEDIATE');
        }
        try {
            $occupancy = $this->occupancy($date, $settings);
            if (($occupancy[$start] ?? 0) >= $settings['capacity']) {
                $this->releaseLock($isMysql, $lockName, false);
                return ['status' => 'full', 'booking_id' => null, 'end' => null];
            }
            $dup = $this->db->prepare(
                "SELECT id FROM online_bookings
                 WHERE booking_date = ? AND start_time = ? AND LOWER(email) = ?
                   AND status IN ('pending', 'confirmed') LIMIT 1"
            );
            $dup->execute([$date, $start, strtolower(trim((string) $data['email']))]);
            if ($dup->fetch() !== false) {
                $this->releaseLock($isMysql, $lockName, false);
                return ['status' => 'duplicate', 'booking_id' => null, 'end' => null];
            }
            $now = date('Y-m-d H:i:s');
            $this->db->prepare(
                'INSERT INTO online_bookings
                    (booking_date, start_time, end_time, name, email, phone,
                     license_plate, service, notes, status, ip_address,
                     created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $date,
                $start,
                $end,
                trim((string) $data['name']),
                trim((string) $data['email']),
                trim((string) $data['phone']),
                strtoupper(trim((string) $data['license_plate'])),
                trim((string) $data['service']),
                isset($data['notes']) && trim((string) $data['notes']) !== ''
                    ? trim((string) $data['notes']) : null,
                'pending',
                $ip,
                $now,
                $now,
            ]);
            $bookingId = (int) $this->db->lastInsertId();
            $this->releaseLock($isMysql, $lockName, true);
            return ['status' => 'ok', 'booking_id' => $bookingId, 'end' => $end];
        } catch (\Throwable $e) {
            $this->releaseLock($isMysql, $lockName, false);
            throw $e;
        }
    }

    private function releaseLock(bool $isMysql, string $lockName, bool $commit): void
    {
        if ($isMysql) {
            try {
                $this->db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);
            } catch (\Throwable) {
                // Lock vervalt bij disconnect; niets te doen.
            }
            return;
        }
        try {
            $this->db->exec($commit ? 'COMMIT' : 'ROLLBACK');
        } catch (\Throwable) {
            // Geen actieve transactie meer.
        }
    }

    public static function isValidDate(string $date): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return false;
        }
        $parsed = \DateTimeImmutable::createFromFormat('Y-m-d', $date);
        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }

    /** Normaliseer 'H:MM'/'HH:MM'/'HH:MM:SS' naar 'HH:MM', anders null. */
    public static function validTime(string $time): ?string
    {
        if (preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?$/', trim($time), $m) !== 1) {
            return null;
        }
        $hour = (int) $m[1];
        $minute = (int) $m[2];
        if ($hour > 23 || $minute > 59) {
            return null;
        }
        return sprintf('%02d:%02d', $hour, $minute);
    }

    private static function toMinutes(string $time): int
    {
        [$hour, $minute] = array_map('intval', explode(':', $time));
        return $hour * 60 + $minute;
    }

    private static function toTime(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }
}
