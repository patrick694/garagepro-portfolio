<?php

declare(strict_types=1);

namespace GaragePro\Services;

use GaragePro\Core\Database;
use GaragePro\Core\Service;
use GaragePro\Services\CarPassActivityMapper;

/**
 * CarPassService — Car-Pass REST API v3 integratie
 *
 * Car-Pass REST API endpoints:
 *   Production: https://ws-professionals.car-pass.be/api
 *   Beta/Test:  https://ws-professionals.beta.car-pass.be/api
 *
 * Authentication: HTTP Basic Auth (username = vestigingsnummer, password)
 *
 * Flow:
 * 1. POST /observation                         → submit km reading, get requestGuid
 * 2. GET  /observation/{guid}/status            → check status (PROCESSED/ISSUE/ERROR/ONGOING)
 * 3. POST /observation/{guid}/description       → submit work description
 * 4. POST /observation/{guid}/correction        → correct if ISSUE
 * 5. POST /observation/{guid}/confirm           → confirm despite ISSUE
 * 6. POST /observation/{guid}/manual-correction  → correct after PROCESSED
 * 7. GET  /observation/{guid}/status/vhr        → Vehicle History Report (PDF)
 * 8. GET  /activities                           → list standard activity codes
 *
 * @see https://ws-professionals.beta.car-pass.be/api/v3/api-docs
 */
class CarPassService extends Service
{
    private const API_PRODUCTION = 'https://ws-professionals.car-pass.be/api';
    private const API_BETA       = 'https://ws-professionals.beta.car-pass.be/api';

    private const SOFTWARE_BUILDER = 'GaragePro';
    private const SOFTWARE_NAME    = 'GaragePro DMS';
    private const SOFTWARE_VERSION = '2.0.0';

    private ?array $settings = null;

    // ────────────────────────────────────────────────────────────────────
    //  Settings
    // ────────────────────────────────────────────────────────────────────

    /**
     * Get Car-Pass settings from DB
     */
    public function getSettings(): array
    {
        if ($this->settings === null) {
            $this->settings = Database::fetchOne(
                "SELECT * FROM carpass_settings WHERE id = 1"
            ) ?: [];
        }
        return $this->settings;
    }

    /**
     * Update Car-Pass settings
     */
    public function updateSettings(array $data): bool
    {
        $allowed = [
            'username', 'password', 'enterprise_number',
            'entered_organisation', 'sandbox', 'is_active', 'auto_submit',
        ];

        $sets = [];
        $params = [];
        foreach ($data as $key => $value) {
            if (in_array($key, $allowed, true)) {
                $sets[] = "{$key} = ?";
                $params[] = $value;
            }
        }

        if (empty($sets)) {
            return false;
        }

        $sql = "UPDATE carpass_settings SET " . implode(', ', $sets) . " WHERE id = 1";
        Database::execute($sql, $params);
        $this->settings = null;
        return true;
    }

    /**
     * Get API base URL based on sandbox setting
     */
    private function getApiUrl(): string
    {
        $settings = $this->getSettings();
        return !empty($settings['sandbox']) ? self::API_BETA : self::API_PRODUCTION;
    }

    // ────────────────────────────────────────────────────────────────────
    //  Core API Operations
    // ────────────────────────────────────────────────────────────────────

    /**
     * Submit a new observation (km reading) for a workorder
     *
     * @param int $workorderId  Workorder ID
     * @param int|null $overrideMileage  Optional: override mileage (from frontend input)
     */
    public function submitObservation(int $workorderId, ?int $overrideMileage = null): array
    {
        $settings = $this->getSettings();
        if (empty($settings['is_active'])) {
            return ['success' => false, 'error' => 'Car-Pass integratie is niet actief'];
        }
        if (empty($settings['username']) || empty($settings['password'])) {
            return ['success' => false, 'error' => 'Car-Pass credentials niet geconfigureerd'];
        }

        // Get workorder + vehicle data
        $workorder = Database::fetchOne(
            "SELECT w.*, v.vin, v.license_plate, v.mileage, v.id AS vid
             FROM workorders w
             LEFT JOIN vehicles v ON v.id = w.vehicle_id
             WHERE w.id = ?",
            [$workorderId]
        );

        if (!$workorder) {
            return ['success' => false, 'error' => 'Werkorder niet gevonden'];
        }

        if (empty($workorder['vin']) && empty($workorder['license_plate'])) {
            return ['success' => false, 'error' => 'Voertuig heeft geen chassisnummer of nummerplaat'];
        }

        // Priority: 1) override from request, 2) km_in from workorder, 3) vehicle mileage
        $mileage = $overrideMileage
            ?? (((int) ($workorder['km_in'] ?? 0)) > 0 ? (int) $workorder['km_in'] : null)
            ?? (int) ($workorder['mileage'] ?? 0);

        if ($mileage <= 0) {
            return ['success' => false, 'error' => 'Kilometerstand is 0 — vul eerst de juiste km-stand in'];
        }

        // Save km_in on workorder if not yet set
        if (empty($workorder['km_in']) || $overrideMileage) {
            Database::execute(
                "UPDATE workorders SET km_in = ? WHERE id = ?",
                [$mileage, $workorderId]
            );
        }

        // Update vehicle mileage if the new reading is higher
        if (!empty($workorder['vid'])) {
            $currentVehicleMileage = (int) ($workorder['mileage'] ?? 0);
            if ($mileage > $currentVehicleMileage) {
                Database::execute(
                    "UPDATE vehicles SET mileage = ? WHERE id = ?",
                    [$mileage, $workorder['vid']]
                );
            }
        }

        // Build observation payload
        $payload = [
            'odometerReading'        => $mileage,
            'odometerReadingDate'    => date('Y-m-d'),
            'observationType'        => 'REPAIR_MAINTENANCE_SERVICE',
            'enterpriseOrganisation' => $settings['enterprise_number'],
            'enteredOrganisation'    => $settings['entered_organisation'] ?: $settings['enterprise_number'],
        ];

        // Prefer VIN, fallback to license plate
        if (!empty($workorder['vin'])) {
            $payload['vin'] = strtoupper(trim($workorder['vin']));
        } else {
            // Format license plate: remove spaces/dashes
            $plate = preg_replace('/[\s\-]/', '', $workorder['license_plate']);
            $payload['licensePlate'] = strtoupper($plate ?? '');
        }

        // Submit to Car-Pass API
        $response = $this->carpassRequest('POST', '/observation', $payload);

        // Save observation record
        $observationData = [
            'workorder_id'        => $workorderId,
            'vehicle_id'          => $workorder['vid'] ?? null,
            'vin'                 => $workorder['vin'] ?? null,
            'license_plate'       => $workorder['license_plate'] ?? null,
            'odometer_reading'    => $mileage,
            'odometer_reading_date' => date('Y-m-d'),
            'observation_type'    => 'REPAIR_MAINTENANCE_SERVICE',
            'request_data'        => json_encode($payload),
            'response_data'       => json_encode($response),
        ];

        if (isset($response['success']) && $response['success'] === false) {
            $observationData['status'] = 'error';
            $observationData['error_message'] = $response['error'] ?? 'Onbekende fout';

            Database::execute(
                "INSERT INTO carpass_observations
                 (workorder_id, vehicle_id, vin, license_plate, odometer_reading,
                  odometer_reading_date, observation_type, status, error_message,
                  request_data, response_data)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [
                    $observationData['workorder_id'],
                    $observationData['vehicle_id'],
                    $observationData['vin'],
                    $observationData['license_plate'],
                    $observationData['odometer_reading'],
                    $observationData['odometer_reading_date'],
                    $observationData['observation_type'],
                    'error',
                    $observationData['error_message'],
                    $observationData['request_data'],
                    $observationData['response_data'],
                ]
            );

            // Update workorder status
            Database::execute(
                "UPDATE workorders SET carpass_status = 'error' WHERE id = ?",
                [$workorderId]
            );

            return ['success' => false, 'error' => $observationData['error_message']];
        }

        // Success — store requestGuid
        $requestGuid = $response['data']['requestGuid'] ?? $response['requestGuid'] ?? null;

        Database::execute(
            "INSERT INTO carpass_observations
             (workorder_id, vehicle_id, request_guid, vin, license_plate,
              odometer_reading, odometer_reading_date, observation_type,
              status, request_data, response_data)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'submitted', ?, ?)",
            [
                $workorderId,
                $observationData['vehicle_id'],
                $requestGuid,
                $observationData['vin'],
                $observationData['license_plate'],
                $mileage,
                date('Y-m-d'),
                'REPAIR_MAINTENANCE_SERVICE',
                $observationData['request_data'],
                json_encode($response),
            ]
        );

        // Update workorder
        Database::execute(
            "UPDATE workorders
             SET carpass_status = 'submitted',
                 carpass_request_guid = ?,
                 carpass_submitted_at = NOW()
             WHERE id = ?",
            [$requestGuid, $workorderId]
        );

        // Update vehicle's last reading
        if (!empty($workorder['vid'])) {
            Database::execute(
                "UPDATE vehicles
                 SET mileage = GREATEST(COALESCE(mileage, 0), ?),
                     carpass_last_reading = ?,
                     carpass_last_date = CURDATE()
                 WHERE id = ?",
                [$mileage, $mileage, $workorder['vid']]
            );
        }

        return [
            'success'      => true,
            'request_guid' => $requestGuid,
            'message'      => "Kilometerstand {$mileage} km verstuurd naar Car-Pass",
        ];
    }

    /**
     * Check the status of a submitted observation
     */
    public function checkStatus(string $requestGuid): array
    {
        $settings = $this->getSettings();
        if (empty($settings['is_active'])) {
            return ['success' => false, 'error' => 'Car-Pass integratie is niet actief'];
        }

        $response = $this->carpassRequest('GET', "/observation/{$requestGuid}/status");

        if (isset($response['success']) && $response['success'] === false) {
            return $response;
        }

        $status = $response['status'] ?? $response['data']['status'] ?? 'UNKNOWN';
        $descriptionToBeSent = $response['descriptionToBeSent']
            ?? $response['data']['descriptionToBeSent'] ?? false;

        // Map Car-Pass status to local status
        $localStatus = $this->mapCarPassStatus($status);

        // Update observation record
        $updateFields = [
            'carpass_status' => $status,
            'status'         => $localStatus,
        ];

        // Handle issues
        $issues = $response['issues'] ?? $response['data']['issues'] ?? [];
        if (!empty($issues)) {
            $issue = $issues[0]; // Primary issue
            $updateFields['issue_type'] = $issue['type'] ?? null;
            $updateFields['issue_description'] = $issue['description']['nl']
                ?? $issue['description']['fr'] ?? null;
        }

        // Handle rejection reason
        if ($status === 'REJECTED') {
            $rejectReason = $response['rejectReason']
                ?? $response['data']['rejectReason'] ?? null;
            if ($rejectReason) {
                $updateFields['error_message'] = $rejectReason;
            }
        }

        Database::execute(
            "UPDATE carpass_observations
             SET carpass_status = ?, status = ?, issue_type = ?,
                 issue_description = ?, error_message = COALESCE(?, error_message),
                 response_data = ?
             WHERE request_guid = ?",
            [
                $updateFields['carpass_status'],
                $updateFields['status'],
                $updateFields['issue_type'] ?? null,
                $updateFields['issue_description'] ?? null,
                $updateFields['error_message'] ?? null,
                json_encode($response),
                $requestGuid,
            ]
        );

        // Update workorder status
        $observation = Database::fetchOne(
            "SELECT workorder_id FROM carpass_observations WHERE request_guid = ?",
            [$requestGuid]
        );
        if ($observation) {
            $woStatus = in_array($localStatus, ['processed', 'confirmed'])
                ? 'processed' : $localStatus;
            Database::execute(
                "UPDATE workorders SET carpass_status = ? WHERE id = ?",
                [$woStatus, $observation['workorder_id']]
            );
        }

        return [
            'success'              => true,
            'status'               => $status,
            'local_status'         => $localStatus,
            'description_required' => $descriptionToBeSent,
            'issues'               => $issues,
            'reject_reason'        => $response['rejectReason'] ?? null,
        ];
    }

    /**
     * Submit work description for an observation
     */
    public function submitDescription(
        string $requestGuid,
        array $activities,
        array $jobDescriptions
    ): array {
        $settings = $this->getSettings();
        if (empty($settings['is_active'])) {
            return ['success' => false, 'error' => 'Car-Pass integratie is niet actief'];
        }

        if (empty($activities)) {
            return ['success' => false, 'error' => 'Minstens één activiteit is verplicht'];
        }
        if (empty($jobDescriptions)) {
            return ['success' => false, 'error' => 'Minstens één werkbeschrijving is verplicht'];
        }

        // Format activities for Car-Pass API
        $formattedActivities = [];
        foreach ($activities as $activity) {
            $formattedActivities[] = [
                'mainActivity' => $activity['mainActivity']
                    ?? $activity['main'] ?? 'REPAIR_ADJUST',
                'subActivity'  => $activity['subActivity']
                    ?? $activity['sub'] ?? 'OTHER',
            ];
        }

        $payload = [
            'activities'      => $formattedActivities,
            'jobDescriptions' => array_map(
                fn(string $desc) => mb_substr(trim($desc), 0, 500),
                $jobDescriptions
            ),
        ];

        $response = $this->carpassRequest(
            'POST',
            "/observation/{$requestGuid}/description",
            $payload
        );

        if (isset($response['success']) && $response['success'] === false) {
            return $response;
        }

        // Mark description as sent
        Database::execute(
            "UPDATE carpass_observations SET description_sent = 1 WHERE request_guid = ?",
            [$requestGuid]
        );

        return [
            'success' => true,
            'message' => 'Werkbeschrijving verstuurd naar Car-Pass',
        ];
    }

    /**
     * Submit correction for an observation with ISSUE status
     */
    public function submitCorrection(string $requestGuid, array $correctionData): array
    {
        $settings = $this->getSettings();
        if (empty($settings['is_active'])) {
            return ['success' => false, 'error' => 'Car-Pass integratie is niet actief'];
        }

        // Build correction payload
        $payload = [
            'odometerReading'        => (int) $correctionData['odometerReading'],
            'odometerReadingDate'    => $correctionData['odometerReadingDate'] ?? date('Y-m-d'),
            'observationType'        => 'REPAIR_MAINTENANCE_SERVICE',
            'enterpriseOrganisation' => $settings['enterprise_number'],
            'enteredOrganisation'    => $settings['entered_organisation'] ?: $settings['enterprise_number'],
        ];

        if (!empty($correctionData['vin'])) {
            $payload['vin'] = strtoupper(trim($correctionData['vin']));
        } elseif (!empty($correctionData['licensePlate'])) {
            $payload['licensePlate'] = strtoupper(
                preg_replace('/[\s\-]/', '', $correctionData['licensePlate']) ?? ''
            );
        }

        $response = $this->carpassRequest(
            'POST',
            "/observation/{$requestGuid}/correction",
            $payload
        );

        if (isset($response['success']) && $response['success'] === false) {
            return $response;
        }

        $newGuid = $response['data']['requestGuid']
            ?? $response['requestGuid'] ?? $requestGuid;

        // Update observation
        Database::execute(
            "UPDATE carpass_observations
             SET status = 'corrected', request_guid = ?,
                 odometer_reading = ?, response_data = ?
             WHERE request_guid = ?",
            [
                $newGuid,
                $payload['odometerReading'],
                json_encode($response),
                $requestGuid,
            ]
        );

        // Update workorder guid if changed
        if ($newGuid !== $requestGuid) {
            Database::execute(
                "UPDATE workorders SET carpass_request_guid = ? WHERE carpass_request_guid = ?",
                [$newGuid, $requestGuid]
            );
        }

        return [
            'success'      => true,
            'request_guid' => $newGuid,
            'message'      => 'Correctie verstuurd naar Car-Pass',
        ];
    }

    /**
     * Confirm observation despite issues
     */
    public function confirmObservation(string $requestGuid): array
    {
        $settings = $this->getSettings();
        if (empty($settings['is_active'])) {
            return ['success' => false, 'error' => 'Car-Pass integratie is niet actief'];
        }

        $response = $this->carpassRequest(
            'POST',
            "/observation/{$requestGuid}/confirm"
        );

        if (isset($response['success']) && $response['success'] === false) {
            return $response;
        }

        $newGuid = $response['data']['requestGuid']
            ?? $response['requestGuid'] ?? $requestGuid;

        Database::execute(
            "UPDATE carpass_observations
             SET status = 'confirmed', request_guid = ?, response_data = ?
             WHERE request_guid = ?",
            [$newGuid, json_encode($response), $requestGuid]
        );

        return [
            'success'      => true,
            'request_guid' => $newGuid,
            'message'      => 'Observatie bevestigd bij Car-Pass',
        ];
    }

    /**
     * Get Vehicle History Report (VHR)
     */
    public function getVehicleHistory(string $requestGuid, string $language = 'NL'): array
    {
        $settings = $this->getSettings();
        if (empty($settings['is_active'])) {
            return ['success' => false, 'error' => 'Car-Pass integratie is niet actief'];
        }

        $response = $this->carpassRequest(
            'GET',
            "/observation/{$requestGuid}/status/vhr?language={$language}"
        );

        if (isset($response['success']) && $response['success'] === false) {
            return $response;
        }

        return [
            'success'         => true,
            'file'            => $response['file'] ?? $response['data']['file'] ?? null,
            'public_url'      => $response['publicUrl'] ?? $response['data']['publicUrl'] ?? null,
            'unknown_vehicle' => $response['unknownVehicle'] ?? $response['data']['unknownVehicle'] ?? false,
        ];
    }

    /**
     * Get available activities list from Car-Pass
     */
    public function getActivities(bool $refresh = false): array
    {
        // Return cached if available and not forcing refresh
        if (!$refresh) {
            $cached = Database::fetchAll(
                "SELECT * FROM carpass_activities WHERE cached_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)"
            );
            if (!empty($cached)) {
                return ['success' => true, 'activities' => $cached];
            }
        }

        $settings = $this->getSettings();
        if (empty($settings['is_active'])) {
            // Return hardcoded defaults if not active
            return ['success' => true, 'activities' => $this->getDefaultActivities()];
        }

        $response = $this->carpassRequest('GET', '/activities');

        if (isset($response['success']) && $response['success'] === false) {
            // Fallback to defaults
            return ['success' => true, 'activities' => $this->getDefaultActivities()];
        }

        // Parse and cache activities
        $activities = $response['data'] ?? $response;
        if (is_array($activities)) {
            // Clear old cache
            Database::execute("DELETE FROM carpass_activities");

            foreach ($activities as $main) {
                $mainActivity = $main['mainActivity'] ?? '';
                $subs = $main['subActivities'] ?? [];
                foreach ($subs as $sub) {
                    Database::execute(
                        "INSERT INTO carpass_activities
                         (main_activity, sub_activity, label_nl, label_fr, label_de, label_en,
                          tyre_info_possible, state_of_health_possible)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                         ON DUPLICATE KEY UPDATE
                          label_nl = VALUES(label_nl), label_fr = VALUES(label_fr),
                          label_de = VALUES(label_de), label_en = VALUES(label_en),
                          cached_at = NOW()",
                        [
                            $mainActivity,
                            $sub['subActivity'] ?? '',
                            $sub['nl'] ?? '',
                            $sub['fr'] ?? '',
                            $sub['de'] ?? '',
                            $sub['en'] ?? '',
                            (int) ($sub['tyreInfoPossible'] ?? false),
                            (int) ($sub['stateOfHealthPossible'] ?? false),
                        ]
                    );
                }
            }
        }

        $result = Database::fetchAll("SELECT * FROM carpass_activities ORDER BY main_activity, sub_activity");
        return ['success' => true, 'activities' => $result];
    }

    /**
     * Get observation history for a workorder
     */
    public function getObservations(int $workorderId): array
    {
        $observations = Database::fetchAll(
            "SELECT * FROM carpass_observations
             WHERE workorder_id = ?
             ORDER BY created_at DESC",
            [$workorderId]
        );

        return ['success' => true, 'observations' => $observations];
    }

    /**
     * Test connection to Car-Pass API
     */
    public function testConnection(): array
    {
        $settings = $this->getSettings();
        if (empty($settings['username']) || empty($settings['password'])) {
            return [
                'success' => false,
                'error'   => 'Vul gebruikersnaam en wachtwoord in',
            ];
        }

        // Try fetching activities as a connection test
        $response = $this->carpassRequest('GET', '/activities');

        if (isset($response['success']) && $response['success'] === false) {
            return [
                'success' => false,
                'error'   => $response['error'] ?? 'Verbinding mislukt',
            ];
        }

        return [
            'success' => true,
            'message' => 'Verbinding met Car-Pass succesvol!',
            'api_url' => $this->getApiUrl(),
        ];
    }

    // ────────────────────────────────────────────────────────────────────
    //  HTTP Client
    // ────────────────────────────────────────────────────────────────────

    /**
     * Execute Car-Pass API request with Basic Auth
     *
     * @param string $method  HTTP method (GET, POST)
     * @param string $endpoint API path (e.g., /observation)
     * @param array|null $data Request body (for POST)
     * @return array Response data
     */
    private function carpassRequest(string $method, string $endpoint, ?array $data = null): array
    {
        $settings = $this->getSettings();
        $url = $this->getApiUrl() . $endpoint;
        $username = $settings['username'] ?? '';
        $password = $settings['password'] ?? '';

        $ch = curl_init();

        $headers = [
            'Content-Type: application/json',
            'Accept: application/json',
            'client-software-builder: ' . self::SOFTWARE_BUILDER,
            'client-software-name: ' . self::SOFTWARE_NAME,
            'client-software-version: ' . self::SOFTWARE_VERSION,
        ];

        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_HTTPAUTH       => CURLAUTH_BASIC,
            CURLOPT_USERPWD        => "{$username}:{$password}",
        ]);

        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            if ($data !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
            }
        }

        $responseBody = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        unset($ch);

        // Log request/response for debugging
        $this->logRequest($method, $endpoint, $data, $responseBody, $httpCode);

        if ($curlError) {
            return [
                'success' => false,
                'error'   => "Verbindingsfout: {$curlError}",
            ];
        }

        if ($httpCode === 401) {
            return [
                'success' => false,
                'error'   => 'Authenticatie mislukt — controleer gebruikersnaam en wachtwoord',
            ];
        }

        if ($httpCode === 400) {
            $decoded = json_decode((string) $responseBody, true) ?: [];
            $errors = $decoded['errors'] ?? [];
            $errorMsg = '';
            foreach ($errors as $err) {
                $field = $err['field'] ?? 'unknown';
                $msg = $err['message'] ?? '';
                $errorMsg .= "{$field}: {$msg}\n";
            }
            return [
                'success' => false,
                'error'   => trim($errorMsg) ?: 'Ongeldige request data',
                'details' => $errors,
            ];
        }

        if ($httpCode >= 500) {
            return [
                'success' => false,
                'error'   => "Car-Pass serverfout (HTTP {$httpCode})",
            ];
        }

        $decoded = json_decode((string) $responseBody, true);

        if ($decoded === null && $httpCode !== 200) {
            return [
                'success' => false,
                'error'   => "Ongeldig antwoord van Car-Pass (HTTP {$httpCode})",
            ];
        }

        return $decoded ?: [];
    }

    /**
     * Log API request for debugging
     */
    private function logRequest(
        string $method,
        string $endpoint,
        ?array $data,
        mixed $response,
        int $httpCode
    ): void {
        $logDir = dirname(__DIR__, 2) . '/logs';
        if (!is_dir($logDir)) {
            mkdir($logDir, 0755, true);
        }

        $logEntry = sprintf(
            "[%s] %s %s → HTTP %d\nRequest: %s\nResponse: %s\n---\n",
            date('Y-m-d H:i:s'),
            $method,
            $endpoint,
            $httpCode,
            $data ? json_encode($data, JSON_PRETTY_PRINT) : '(none)',
            is_string($response) ? mb_substr($response, 0, 2000) : '(empty)'
        );

        file_put_contents(
            $logDir . '/carpass.log',
            $logEntry,
            FILE_APPEND | LOCK_EX
        );
    }

    // ────────────────────────────────────────────────────────────────────
    //  Helpers
    // ────────────────────────────────────────────────────────────────────

    /**
     * Map Car-Pass API status to local enum
     */
    private function mapCarPassStatus(string $status): string
    {
        return match ($status) {
            'PROCESSED'       => 'processed',
            'ISSUE'           => 'issue',
            'ERROR'           => 'error',
            'ONGOING'         => 'ongoing',
            'REJECTED'        => 'rejected',
            'REVIEWING'       => 'reviewing',
            'WAITING_FOR_DIV' => 'waiting_div',
            default           => 'submitted',
        };
    }

    /**
     * Map werkorder beschrijving naar Car-Pass activiteiten-codes.
     * Delegeert naar CarPassActivityMapper voor beter testbare code.
     *
     * @see CarPassActivityMapper::map()
     */
    public function mapWerkorderToActivity(string $description): array
    {
        $mapper  = new CarPassActivityMapper();
        $results = $mapper->map($description);

        if (!empty($results)) {
            return [
                'mainActivity' => $results[0]['code'],
                'subActivity'  => $results[0]['code'],
                'activities'   => $results,
            ];
        }

        return ['mainActivity' => 'REPAIR_ADJUST', 'subActivity' => 'OTHER', 'activities' => []];
    }

    /** @internal Originele keyword-gebaseerde mapping (bewaard als fallback reference) */
    private function _legacyMapWerkorderToActivity(string $description): array
    {
        $description = mb_strtolower($description);
        $mappings = [
            'onderhoud'             => ['MAINTENANCE', 'PERIODIC_MAINTENANCE'],
            'onderhoudsbeurt'       => ['MAINTENANCE', 'PERIODIC_MAINTENANCE'],
            'service'               => ['MAINTENANCE', 'PERIODIC_MAINTENANCE'],
            'olie'                  => ['MAINTENANCE', 'PERIODIC_MAINTENANCE'],
            'keuring'               => ['DIAGNOSTICS_REVIEW', 'TECHNICAL_INSPECTION_CHECK'],
            'inspectie'             => ['DIAGNOSTICS_REVIEW', 'VISUAL_INSPECTION'],
            'diagnose'              => ['DIAGNOSTICS_REVIEW', 'VISUAL_INSPECTION'],
            'airco'                 => ['REPAIR_ADJUST', 'AIR_CONDITIONING'],
            'rem'                   => ['REPAIR_ADJUST', 'BRAKES'],
            'remmen'                => ['REPAIR_ADJUST', 'BRAKES'],
            'ophanging'             => ['REPAIR_ADJUST', 'SUSPENSION'],
            'uitlaat'               => ['REPAIR_ADJUST', 'EXHAUST_MUFFLER'],
            'motor'                 => ['REPLACE_ASSEMBLE', 'COMPLETE_ENGINE'],
            'versnelling'           => ['REPLACE_ASSEMBLE', 'GEARBOX'],
            'koppeling'             => ['REPLACE_ASSEMBLE', 'CLUTCH'],
            'distributie'           => ['REPLACE_ASSEMBLE', 'TIMING_BELT_CHAIN'],
            'turbo'                 => ['REPLACE_ASSEMBLE', 'TURBO'],
            'starter'               => ['REPLACE_ASSEMBLE', 'STARTER'],
            'alternator'            => ['REPLACE_ASSEMBLE', 'ALTERNATOR'],
            'waterpomp'             => ['REPLACE_ASSEMBLE', 'WATER_PUMP'],
            'schokdemper'           => ['REPLACE_ASSEMBLE', 'SHOCK_ABSORBER'],
            'accu'                  => ['REPLACE_ASSEMBLE', 'BATTERY_LOW_VOLTAGE'],
            'batterij'              => ['REPLACE_ASSEMBLE', 'BATTERY_LOW_VOLTAGE'],
            'carrosserie'           => ['BODYWORK', 'DAMAGE_REPAIR'],
            'plaatwerk'             => ['BODYWORK', 'DAMAGE_REPAIR'],
            'spuit'                 => ['BODYWORK', 'COSMETIC_REPAIR'],
            'lak'                   => ['BODYWORK', 'COSMETIC_REPAIR'],
            'deuk'                  => ['BODYWORK', 'DAMAGE_REPAIR'],
            'schade'                => ['BODYWORK', 'DAMAGE_REPAIR'],
            'ruit'                  => ['BODYWORK', 'REPLACE_WINDOW'],
            'band'                  => ['TYRES', 'NEW_TYRES'],
            'banden'                => ['TYRES', 'NEW_TYRES'],
            'wissel'                => ['TYRES', 'SEASON_CHANGE_TYRES'],
            'winterband'            => ['TYRES', 'SEASON_CHANGE_TYRES'],
            'zomerband'             => ['TYRES', 'SEASON_CHANGE_TYRES'],
            'uitlijning'            => ['TYRES', 'WHEEL_ALIGNMENT'],
            'spoor'                 => ['TYRES', 'WHEEL_ALIGNMENT'],
            'pechverhelping'        => ['ROADSIDE_ASSISTANCE', 'ROADSIDE_ASSISTANCE'],
            'elektronica'           => ['REPAIR_ADJUST', 'ELECTRONICS'],
            'verlichting'           => ['REPAIR_ADJUST', 'LIGHTS'],
            'lamp'                  => ['REPAIR_ADJUST', 'LIGHTS'],
            'interieur'             => ['REPAIR_ADJUST', 'INTERIOR'],
        ];

        foreach ($mappings as $keyword => $activity) {
            if (str_contains($description, $keyword)) {
                return [
                    'mainActivity' => $activity[0],
                    'subActivity'  => $activity[1],
                ];
            }
        }

        // Default: OTHER
        return [
            'mainActivity' => 'REPAIR_ADJUST',
            'subActivity'  => 'OTHER',
        ];
    }

    /**
     * Fallback activiteitenlijst (API niet bereikbaar).
     * Delegeert naar CarPassActivityMapper::getAllActivities().
     */
    private function getDefaultActivities(): array
    {
        $mapper     = new CarPassActivityMapper();
        $fromMapper = $mapper->getAllActivities();
        if (!empty($fromMapper)) {
            return array_map(fn($a) => [
                'main_activity' => $a['code'],
                'sub_activity'  => $a['code'],
                'label_nl'      => $a['label'],
            ], $fromMapper);
        }

        // Absolute fallback
        return [
            ['main_activity' => 'MAINTENANCE', 'sub_activity' => 'PERIODIC_MAINTENANCE', 'label_nl' => 'Periodiek onderhoud'],
            ['main_activity' => 'DIAGNOSTICS_REVIEW', 'sub_activity' => 'TECHNICAL_INSPECTION_CHECK', 'label_nl' => 'Technische keuring'],
            ['main_activity' => 'DIAGNOSTICS_REVIEW', 'sub_activity' => 'VISUAL_INSPECTION', 'label_nl' => 'Visuele inspectie'],
            ['main_activity' => 'REPAIR_ADJUST', 'sub_activity' => 'BRAKES', 'label_nl' => 'Remmen'],
            ['main_activity' => 'REPAIR_ADJUST', 'sub_activity' => 'AIR_CONDITIONING', 'label_nl' => 'Airconditioning'],
            ['main_activity' => 'REPAIR_ADJUST', 'sub_activity' => 'ELECTRONICS', 'label_nl' => 'Elektronica'],
            ['main_activity' => 'REPAIR_ADJUST', 'sub_activity' => 'SUSPENSION', 'label_nl' => 'Ophanging'],
            ['main_activity' => 'REPAIR_ADJUST', 'sub_activity' => 'LIGHTS', 'label_nl' => 'Verlichting'],
            ['main_activity' => 'REPAIR_ADJUST', 'sub_activity' => 'OTHER', 'label_nl' => 'Overige reparatie'],
            ['main_activity' => 'REPLACE_ASSEMBLE', 'sub_activity' => 'COMPLETE_ENGINE', 'label_nl' => 'Motor'],
            ['main_activity' => 'REPLACE_ASSEMBLE', 'sub_activity' => 'GEARBOX', 'label_nl' => 'Versnellingsbak'],
            ['main_activity' => 'REPLACE_ASSEMBLE', 'sub_activity' => 'CLUTCH', 'label_nl' => 'Koppeling'],
            ['main_activity' => 'REPLACE_ASSEMBLE', 'sub_activity' => 'TIMING_BELT_CHAIN', 'label_nl' => 'Distributieriem'],
            ['main_activity' => 'REPLACE_ASSEMBLE', 'sub_activity' => 'TURBO', 'label_nl' => 'Turbo'],
            ['main_activity' => 'REPLACE_ASSEMBLE', 'sub_activity' => 'SHOCK_ABSORBER', 'label_nl' => 'Schokdemper'],
            ['main_activity' => 'REPLACE_ASSEMBLE', 'sub_activity' => 'BATTERY_LOW_VOLTAGE', 'label_nl' => 'Accu'],
            ['main_activity' => 'BODYWORK', 'sub_activity' => 'DAMAGE_REPAIR', 'label_nl' => 'Schade herstel'],
            ['main_activity' => 'BODYWORK', 'sub_activity' => 'COSMETIC_REPAIR', 'label_nl' => 'Cosmetische reparatie'],
            ['main_activity' => 'BODYWORK', 'sub_activity' => 'REPLACE_WINDOW', 'label_nl' => 'Ruit vervangen'],
            ['main_activity' => 'TYRES', 'sub_activity' => 'NEW_TYRES', 'label_nl' => 'Nieuwe banden'],
            ['main_activity' => 'TYRES', 'sub_activity' => 'SEASON_CHANGE_TYRES', 'label_nl' => 'Seizoenswisseling'],
            ['main_activity' => 'TYRES', 'sub_activity' => 'WHEEL_ALIGNMENT', 'label_nl' => 'Uitlijning'],
        ];
    }
}
