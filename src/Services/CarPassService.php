<?php

declare(strict_types=1);

namespace GaragePro\Services;

use GaragePro\Core\Database;
use GaragePro\Utils\Crypto;
use GaragePro\Core\Service;
use GaragePro\Services\CarPassActivityMapper;
use GaragePro\Utils\Vin;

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

    /** Statussen waarin een observatie actief is (één per werkbon, GP-069). */
    public const ACTIVE_STATUSES = [
        'queued', 'sending', 'submitted', 'ongoing', 'reviewing',
        'waiting_div', 'processed', 'confirmed', 'corrected',
    ];

    /** Statussen waarna opnieuw proberen dezelfde rij hergebruikt. */
    public const RETRYABLE_STATUSES = ['failed', 'error', 'issue', 'rejected'];

    /** Plausibele bovengrens km-stand (sanity, geen wettelijke grens). */
    public const MAX_MILEAGE = 2000000;

    /** Bewaartermijn carpass.log in dagen (GP-069). */
    public const LOG_RETENTION_DAYS = 30;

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
            if (!empty($this->settings['password'])) {
                $this->settings['password'] = Crypto::decrypt($this->settings['password']);
            }
        }
        return $this->settings;
    }

    /**
     * Update Car-Pass settings
     */
    /** @var string[] */
    public const SETTINGS_FIELDS = [
        'username', 'password', 'enterprise_number',
        'entered_organisation', 'sandbox', 'is_active', 'auto_submit', 'mock_mode',
    ];

    public function updateSettings(array $data): bool
    {
        \GaragePro\Config\DemoMode::assertNotDemo('Car-Pass');
        $allowed = self::SETTINGS_FIELDS;

        $sets = [];
        $params = [];
        foreach ($data as $key => $value) {
            if ($key === 'password' && ((string) $value === '' || str_contains((string) $value, '•'))) {
                continue;
            }
            if (in_array($key, $allowed, true)) {
                $sets[] = "{$key} = ?";
                if ($key === 'password') {
                    $params[] = Crypto::encrypt((string) $value);
                } elseif (in_array($key, ['enterprise_number', 'entered_organisation'], true)) {
                    // Genormaliseerd 10-cijferig ondernemingsnummer bewaren.
                    $params[] = BelgianInvoice::enterpriseNumber((string) $value)
                        ?? trim((string) $value);
                } else {
                    $params[] = $value;
                }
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
    /** @return non-empty-string */
    private function getApiUrl(): string
    {
        $settings = $this->getSettings();
        return !empty($settings['sandbox']) ? self::API_BETA : self::API_PRODUCTION;
    }

    // ────────────────────────────────────────────────────────────────────
    //  Core API Operations
    // ────────────────────────────────────────────────────────────────────

    /**
     * Voertuigidentificatie voor Car-Pass: chassisnummer (VIN) is
     * primair, nummerplaat alleen als er geen VIN is. Een ingevuld
     * maar ongeldig VIN wordt eerlijk geweigerd (geen stille
     * terugval op de plaat en geen ongeldig nummer naar Car-Pass).
     *
     * @return array{ok: bool, error: ?string, identification: ?string,
     *               vin: ?string, license_plate: ?string,
     *               payload: array<string, string>}
     */
    public static function identification(?string $vin, ?string $licensePlate): array
    {
        $normalizedVin = Vin::normalize($vin);
        $plate = strtoupper((string) preg_replace('/[\s\-]/', '', trim((string) $licensePlate)));
        $plate = $plate === '' ? null : $plate;
        if ($normalizedVin !== null) {
            $vinError = Vin::errorMessage($normalizedVin);
            if ($vinError !== null) {
                return [
                    'ok' => false,
                    'error' => $vinError . '. Corrigeer het chassisnummer op het voertuig'
                        . ' of verwijder het om op nummerplaat te melden bij Car-Pass.',
                    'identification' => null,
                    'vin' => $normalizedVin,
                    'license_plate' => $plate,
                    'payload' => [],
                ];
            }
            return [
                'ok' => true,
                'error' => null,
                'identification' => 'vin',
                'vin' => $normalizedVin,
                'license_plate' => $plate,
                'payload' => ['vin' => $normalizedVin],
            ];
        }
        if ($plate !== null) {
            return [
                'ok' => true,
                'error' => null,
                'identification' => 'license_plate',
                'vin' => null,
                'license_plate' => $plate,
                'payload' => ['licensePlate' => $plate],
            ];
        }
        return [
            'ok' => false,
            'error' => 'Voertuig heeft geen chassisnummer (VIN) of nummerplaat;'
                . ' vul het chassisnummer in op het voertuig om bij Car-Pass te melden.',
            'identification' => null,
            'vin' => null,
            'license_plate' => null,
            'payload' => [],
        ];
    }

    /**
     * Verstuur (of hervat) de Car-Pass-melding voor een werkbon.
     *
     * Eén idempotent pad voor directe submit, queue-job en retry
     * (GP-069): een bestaande actieve observatie wordt nooit opnieuw
     * als nieuwe observatie verstuurd. Staat de observatie al bij
     * Car-Pass maar ontbreekt de werkbeschrijving nog, dan hervat
     * deze flow alleen statuscontrole + werkbeschrijving (GP-068).
     *
     * @return array<string, mixed>
     */
    public function submitObservation(
        int $workorderId,
        ?int $overrideMileage = null,
        ?string $overrideDescription = null
    ): array {
        \GaragePro\Config\DemoMode::assertNotDemo('Car-Pass');
        $workorder = $this->fetchWorkorder($workorderId);
        if (!$workorder) {
            return [
                'success' => false,
                'error' => 'Werkorder niet gevonden',
                'code' => 'NOT_FOUND',
            ];
        }
        $latest = $this->latestObservation($workorderId);
        $status = $latest ? (string) $latest['status'] : null;

        // Al afgeronde melding blijft idempotent teruggeven, ook als
        // de integratie intussen uitgeschakeld is (job-retry).
        if (
            $latest
            && in_array($status, self::ACTIVE_STATUSES, true)
            && (!empty($latest['description_sent'])
                || in_array($status, ['processed', 'confirmed'], true))
        ) {
            return $this->duplicateResult($latest);
        }

        $settings = $this->getSettings();
        if (empty($settings['is_active'])) {
            return ['success' => false, 'error' => 'Car-Pass integratie is niet actief'];
        }
        if (
            empty($settings['mock_mode'])
            && (empty($settings['username']) || empty($settings['password']))
        ) {
            return ['success' => false, 'error' => 'Car-Pass credentials niet geconfigureerd'];
        }

        if ($latest && in_array($status, self::ACTIVE_STATUSES, true)) {
            if ($status === 'sending' && !$this->isStaleSending($latest)) {
                return [
                    'success' => false,
                    'error' => 'Car-Pass verzending loopt al',
                    'code' => 'ALREADY_SENDING',
                    'observation_id' => (int) $latest['id'],
                    'status' => 'sending',
                ];
            }
            if ($status === 'queued' || $status === 'sending') {
                // Klaargezette (of vastgelopen) observatie claimen en
                // versturen met de vastgelegde km/datum/beschrijving;
                // alleen een expliciete body mag die nog bijstellen.
                $data = self::resolveRetryData($latest, $overrideMileage, $overrideDescription);
                $error = $this->validateForSend($workorder, $data['mileage'], $settings);
                if ($error !== null) {
                    return $error;
                }
                if (!$this->claimObservation($latest)) {
                    return [
                        'success' => false,
                        'error' => 'Car-Pass verzending loopt al',
                        'code' => 'ALREADY_SENDING',
                        'observation_id' => (int) $latest['id'],
                    ];
                }
                return $this->sendClaimedObservation($workorder, $latest, $data, $settings);
            }
            // Observatie staat al bij Car-Pass.
            if (!empty($latest['description_sent']) || in_array($status, ['processed', 'confirmed'], true)) {
                return $this->duplicateResult($latest);
            }
            if (empty($latest['request_guid'])) {
                return [
                    'success' => false,
                    'error' => 'Car-Pass observatie heeft geen requestGuid;'
                        . ' gebruik opnieuw proberen op de werkbon',
                    'code' => 'CARPASS_ISSUE',
                    'observation_id' => (int) $latest['id'],
                    'status' => $status,
                ];
            }
            // Hervat alleen status + werkbeschrijving, geen nieuwe
            // observatie (job-retry na een beschrijvingsfout).
            if ($overrideDescription !== null && trim($overrideDescription) !== '') {
                $description = mb_substr(trim($overrideDescription), 0, 1000);
                Database::execute(
                    'UPDATE carpass_observations SET work_description = ?, activities_json = ?'
                    . ' WHERE id = ? AND description_sent = 0',
                    [
                        $description,
                        json_encode((new CarPassActivityMapper())->map($description)),
                        (int) $latest['id'],
                    ]
                );
                $latest['work_description'] = $description;
            }
            return $this->completeSubmission($latest);
        }

        if ($latest && in_array($status, ['issue', 'rejected'], true)) {
            return [
                'success' => false,
                'error' => 'Car-Pass meldt een probleem met deze observatie;'
                    . ' corrigeer of probeer opnieuw via de werkbon',
                'code' => 'CARPASS_ISSUE',
                'observation_id' => (int) $latest['id'],
                'status' => $status,
                'request_guid' => $latest['request_guid'],
            ];
        }

        if ($latest && in_array($status, ['failed', 'error'], true)) {
            // Job-retry/directe retry: dezelfde rij, oorspronkelijke
            // km/datum/beschrijving (expliciete body mag corrigeren).
            $data = self::resolveRetryData($latest, $overrideMileage, $overrideDescription);
            $error = $this->validateForSend($workorder, $data['mileage'], $settings);
            if ($error !== null) {
                return $error;
            }
            if (!$this->claimObservation($latest)) {
                return [
                    'success' => false,
                    'error' => 'Car-Pass verzending loopt al',
                    'code' => 'ALREADY_SENDING',
                    'observation_id' => (int) $latest['id'],
                ];
            }
            return $this->sendClaimedObservation($workorder, $latest, $data, $settings);
        }

        // Nog geen observatie: rij aanmaken onder werkbon-lock zodat
        // een gelijktijdige queue/submit geen tweede rij maakt.
        $data = $this->prepareNewData($workorder, $overrideMileage, $overrideDescription);
        $error = $this->validateForSend($workorder, $data['mileage'], $settings);
        if ($error !== null) {
            return $error;
        }
        $identification = self::identification(
            $workorder['vin'] ?? null,
            $workorder['license_plate'] ?? null
        );
        $observation = $this->insertObservationLocked(
            $workorder,
            $identification,
            $data,
            'sending',
            1,
            false
        );
        if ($observation === null) {
            // Race verloren: de andere aanvraag heeft de rij gemaakt;
            // herlees en volg het idempotente pad hierboven.
            return $this->submitObservation($workorderId, $overrideMileage, $overrideDescription);
        }
        return $this->sendClaimedObservation($workorder, $observation, $data, $settings);
    }

    /**
     * Verstuur een geclaimde observatie (status sending) en rond af
     * met statuscontrole + werkbeschrijving.
     *
     * @param array<string, mixed> $workorder
     * @param array<string, mixed> $observation
     * @param array{mileage: ?int, odometer_reading_date: ?string,
     *              work_description: string, activities: array<int, mixed>} $data
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    private function sendClaimedObservation(
        array $workorder,
        array $observation,
        array $data,
        array $settings
    ): array {
        $workorderId = (int) $workorder['id'];
        $observationId = (int) $observation['id'];
        $mileage = (int) $data['mileage'];
        $readingDate = $data['odometer_reading_date'] ?: date('Y-m-d');
        $identification = self::identification(
            $workorder['vin'] ?? null,
            $workorder['license_plate'] ?? null
        );

        // Vastgelegde data op de rij bijwerken vóór verzending, zodat
        // een retry exact dezelfde melding herhaalt.
        Database::execute(
            'UPDATE carpass_observations SET vehicle_id = ?, vin = ?, license_plate = ?,'
            . ' odometer_reading = ?, odometer_reading_date = ?, work_description = ?,'
            . ' activities_json = ?, description_sent = 0, error_message = NULL'
            . ' WHERE id = ?',
            [
                $workorder['vid'] ?? null,
                $identification['vin'],
                $identification['license_plate'],
                $mileage,
                $readingDate,
                $data['work_description'],
                json_encode($data['activities']),
                $observationId,
            ]
        );
        Database::execute(
            "UPDATE workorders SET carpass_status = 'sending', km_out = ? WHERE id = ?",
            [$mileage, $workorderId]
        );

        $payload = array_merge([
            'odometerReading' => $mileage,
            'odometerReadingDate' => $readingDate,
            'observationType' => 'REPAIR_MAINTENANCE_SERVICE',
            'enterpriseOrganisation' => BelgianInvoice::enterpriseNumber(
                (string) ($settings['enterprise_number'] ?? '')
            ),
            'enteredOrganisation' => BelgianInvoice::enterpriseNumber(
                (string) ($settings['entered_organisation'] ?? '')
            ) ?? BelgianInvoice::enterpriseNumber(
                (string) ($settings['enterprise_number'] ?? '')
            ),
        ], $identification['payload']);

        if (!empty($settings['mock_mode'])) {
            // Deterministische mock-guid per observatie: een retry van
            // dezelfde rij levert dezelfde guid op, geen duplicaat.
            $response = ['data' => ['requestGuid' => 'mock-' . $workorderId . '-' . $observationId]];
        } else {
            $response = $this->carpassRequest('POST', '/observation', $payload);
        }

        if (isset($response['success']) && $response['success'] === false) {
            $errorMessage = (string) ($response['error'] ?? 'Onbekende fout');
            Database::execute(
                "UPDATE carpass_observations SET status = 'failed', error_message = ?,"
                . ' request_data = ?, response_data = ? WHERE id = ?',
                [
                    $errorMessage,
                    json_encode($payload),
                    json_encode($response),
                    $observationId,
                ]
            );
            Database::execute(
                "UPDATE workorders SET carpass_status = 'failed' WHERE id = ?",
                [$workorderId]
            );
            return [
                'success' => false,
                'error' => $errorMessage,
                'code' => 'SUBMIT_ERROR',
                'observation_id' => $observationId,
                'status' => 'failed',
            ];
        }

        $requestGuid = $response['data']['requestGuid'] ?? $response['requestGuid'] ?? null;
        if (!is_string($requestGuid) || $requestGuid === '') {
            $errorMessage = 'Car-Pass gaf geen requestGuid terug';
            Database::execute(
                "UPDATE carpass_observations SET status = 'failed', error_message = ?,"
                . ' request_data = ?, response_data = ? WHERE id = ?',
                [
                    $errorMessage,
                    json_encode($payload),
                    json_encode($response),
                    $observationId,
                ]
            );
            Database::execute(
                "UPDATE workorders SET carpass_status = 'failed' WHERE id = ?",
                [$workorderId]
            );
            return [
                'success' => false,
                'error' => $errorMessage,
                'code' => 'SUBMIT_ERROR',
                'observation_id' => $observationId,
                'status' => 'failed',
            ];
        }

        Database::execute(
            "UPDATE carpass_observations SET request_guid = ?, status = 'submitted',"
            . ' error_message = NULL, request_data = ?, response_data = ? WHERE id = ?',
            [
                $requestGuid,
                json_encode($payload),
                json_encode($response),
                $observationId,
            ]
        );
        Database::execute(
            "UPDATE workorders SET carpass_status = 'submitted',"
            . ' carpass_request_guid = ?, carpass_submitted_at = NOW() WHERE id = ?',
            [$requestGuid, $workorderId]
        );
        if (!empty($workorder['vid'])) {
            Database::execute(
                'UPDATE vehicles SET mileage = GREATEST(COALESCE(mileage, 0), ?),'
                . ' carpass_last_reading = ?, carpass_last_date = ? WHERE id = ?',
                [$mileage, $mileage, $readingDate, $workorder['vid']]
            );
        }

        $observation['request_guid'] = $requestGuid;
        $observation['status'] = 'submitted';
        $observation['work_description'] = $data['work_description'];
        $observation['activities_json'] = json_encode($data['activities']);
        $observation['description_sent'] = 0;
        $observation['odometer_reading'] = $mileage;
        $observation['odometer_reading_date'] = $readingDate;

        // GP-068: automatisch status controleren + werkbeschrijving
        // versturen; niet alleen de kilometerstand.
        return $this->completeSubmission($observation);
    }

    /**
     * Rond een verstuurde observatie af: statuscontrole, daarna de
     * werkbeschrijving (tenzij Car-Pass een probleem meldt of de
     * beschrijving al verstuurd is), daarna een laatste statuscheck
     * zodat de garagehouder de echte eindstatus ziet.
     *
     * @param array<string, mixed> $observation
     * @return array<string, mixed>
     */
    private function completeSubmission(array $observation): array
    {
        $observationId = (int) $observation['id'];
        $requestGuid = (string) $observation['request_guid'];

        $statusResult = $this->checkStatus($requestGuid);
        if (empty($statusResult['success'])) {
            return [
                'success' => false,
                'error' => 'Observatie verstuurd naar Car-Pass, maar de statuscontrole'
                    . ' mislukte: ' . (string) ($statusResult['error'] ?? 'onbekende fout')
                    . '. Opnieuw proberen hervat zonder dubbele melding.',
                'code' => 'STATUS_CHECK_FAILED',
                'observation_id' => $observationId,
                'request_guid' => $requestGuid,
                'status' => 'submitted',
                'description_sent' => !empty($observation['description_sent']),
            ];
        }

        $localStatus = (string) ($statusResult['local_status'] ?? 'submitted');
        $descriptionSent = !empty($observation['description_sent']);
        if (in_array($localStatus, ['issue', 'rejected', 'failed'], true)) {
            return [
                'success' => true,
                'observation_id' => $observationId,
                'request_guid' => $requestGuid,
                'status' => $localStatus,
                'carpass_status' => $statusResult['status'] ?? null,
                'description_sent' => $descriptionSent,
                'description_required' => (bool) ($statusResult['description_required'] ?? false),
                'issues' => $statusResult['issues'] ?? [],
                'message' => 'Car-Pass meldt een probleem met deze observatie;'
                    . ' zie de werkbon voor correctie of opnieuw proberen',
            ];
        }

        $descriptionRequired = (bool) ($statusResult['description_required'] ?? false);
        if (!$descriptionSent && ($descriptionRequired || $localStatus !== 'processed')) {
            $description = trim((string) ($observation['work_description'] ?? ''));
            if ($description === '') {
                $description = self::buildWorkDescription(null, null, []);
            }
            $activities = json_decode((string) ($observation['activities_json'] ?? '[]'), true);
            if (!is_array($activities) || $activities === []) {
                $activities = (new CarPassActivityMapper())->map($description);
            }
            $descriptionResult = $this->submitDescription(
                $requestGuid,
                $activities,
                [$description]
            );
            if (empty($descriptionResult['success'])) {
                return [
                    'success' => false,
                    'error' => 'Observatie verstuurd naar Car-Pass, maar de'
                        . ' werkbeschrijving mislukte: '
                        . (string) ($descriptionResult['error'] ?? 'onbekende fout')
                        . '. Opnieuw proberen verstuurt alleen de beschrijving.',
                    'code' => 'DESCRIPTION_FAILED',
                    'observation_id' => $observationId,
                    'request_guid' => $requestGuid,
                    'status' => $localStatus,
                    'description_sent' => false,
                    'description_required' => true,
                ];
            }
            $descriptionSent = true;
            $descriptionRequired = false;

            // Laatste statuscheck: eindstatus voor de garagehouder.
            $finalStatus = $this->checkStatus($requestGuid);
            if (!empty($finalStatus['success'])) {
                $localStatus = (string) ($finalStatus['local_status'] ?? $localStatus);
                $statusResult = $finalStatus;
            }
        }

        return [
            'success' => true,
            'observation_id' => $observationId,
            'request_guid' => $requestGuid,
            'status' => $localStatus,
            'carpass_status' => $statusResult['status'] ?? null,
            'description_sent' => $descriptionSent,
            'description_required' => $descriptionRequired,
            'message' => $descriptionSent
                ? 'Kilometerstand en werkbeschrijving verstuurd naar Car-Pass'
                : 'Kilometerstand verstuurd naar Car-Pass',
        ];
    }

    /**
     * Bestaande actieve observatie teruggeven zonder opnieuw te
     * versturen (idempotentie voor dubbele submit/queue/retry).
     *
     * @param array<string, mixed> $observation
     * @return array<string, mixed>
     */
    private function duplicateResult(array $observation): array
    {
        $status = (string) $observation['status'];
        return [
            'success' => true,
            'duplicate' => true,
            'observation_id' => (int) $observation['id'],
            'request_guid' => $observation['request_guid'],
            'status' => $status,
            'status_label' => self::statusLabel($status),
            'odometer_reading' => $observation['odometer_reading'] !== null
                ? (int) $observation['odometer_reading'] : null,
            'odometer_reading_date' => $observation['odometer_reading_date'] ?? null,
            'description_sent' => !empty($observation['description_sent']),
            'work_description' => $observation['work_description'] ?? null,
            'message' => 'Car-Pass-melding bestaat al voor deze werkbon'
                . ' — status: ' . self::statusLabel($status),
        ];
    }

    /**
     * Controleer de status van een verstuurde observatie.
     * In mock-modus wordt de status gesimuleerd op basis van de
     * lokale rij (beschrijving nog te versturen → ONGOING, daarna
     * PROCESSED); er gaat dan geen echt HTTP-verkeer naar Car-Pass.
     *
     * @return array<string, mixed>
     */
    public function checkStatus(string $requestGuid): array
    {
        \GaragePro\Config\DemoMode::assertNotDemo('Car-Pass');
        $settings = $this->getSettings();
        if (empty($settings['is_active'])) {
            return ['success' => false, 'error' => 'Car-Pass integratie is niet actief'];
        }
        $observation = Database::fetchOne(
            'SELECT * FROM carpass_observations WHERE request_guid = ? ORDER BY id DESC LIMIT 1',
            [$requestGuid]
        );
        if (!$observation) {
            return [
                'success' => false,
                'error' => 'Car-Pass observatie niet gevonden',
                'code' => 'NOT_FOUND',
            ];
        }

        if (!empty($settings['mock_mode'])) {
            $mock = self::mockStatus($observation);
            $response = [
                'status' => $mock['status'],
                'descriptionToBeSent' => $mock['descriptionToBeSent'],
                'mock' => true,
            ];
        } else {
            $response = $this->carpassRequest('GET', "/observation/{$requestGuid}/status");
            if (isset($response['success']) && $response['success'] === false) {
                return $response;
            }
        }

        $status = $response['status'] ?? $response['data']['status'] ?? 'UNKNOWN';
        $descriptionToBeSent = $response['descriptionToBeSent']
            ?? $response['data']['descriptionToBeSent'] ?? false;
        $localStatus = $this->mapCarPassStatus((string) $status);
        $issues = $response['issues'] ?? $response['data']['issues'] ?? [];
        $issueType = null;
        $issueDescription = null;
        if (is_array($issues) && $issues !== []) {
            $issue = $issues[0];
            $issueType = $issue['type'] ?? null;
            $issueDescription = $issue['description']['nl']
                ?? $issue['description']['fr'] ?? null;
        }
        $rejectReason = $status === 'REJECTED'
            ? ($response['rejectReason'] ?? $response['data']['rejectReason'] ?? null)
            : null;

        Database::execute(
            'UPDATE carpass_observations SET carpass_status = ?, status = ?,'
            . ' issue_type = ?, issue_description = ?,'
            . ' error_message = COALESCE(?, error_message), response_data = ?'
            . ' WHERE id = ?',
            [
                $status,
                $localStatus,
                $issueType,
                $issueDescription,
                $rejectReason,
                json_encode($response),
                (int) $observation['id'],
            ]
        );
        $woStatus = in_array($localStatus, ['processed', 'confirmed'], true)
            ? 'processed' : $localStatus;
        Database::execute(
            'UPDATE workorders SET carpass_status = ? WHERE id = ?',
            [$woStatus, $observation['workorder_id']]
        );

        return [
            'success' => true,
            'status' => $status,
            'local_status' => $localStatus,
            'status_label' => self::statusLabel($localStatus),
            'description_required' => (bool) $descriptionToBeSent,
            'description_sent' => !empty($observation['description_sent']),
            'issues' => is_array($issues) ? $issues : [],
            'reject_reason' => $rejectReason,
        ];
    }

    /**
     * Verstuur de werkbeschrijving voor een observatie.
     * Idempotent: al verstuurd → duplicate zonder nieuwe API-call.
     *
     * @param array<int, mixed> $activities
     * @param array<int, string> $jobDescriptions
     * @return array<string, mixed>
     */
    public function submitDescription(
        string $requestGuid,
        array $activities,
        array $jobDescriptions
    ): array {
        \GaragePro\Config\DemoMode::assertNotDemo('Car-Pass');
        $settings = $this->getSettings();
        if (empty($settings['is_active'])) {
            return ['success' => false, 'error' => 'Car-Pass integratie is niet actief'];
        }
        $observation = Database::fetchOne(
            'SELECT * FROM carpass_observations WHERE request_guid = ? ORDER BY id DESC LIMIT 1',
            [$requestGuid]
        );
        if (!$observation) {
            return [
                'success' => false,
                'error' => 'Car-Pass observatie niet gevonden',
                'code' => 'NOT_FOUND',
            ];
        }
        if (!empty($observation['description_sent'])) {
            return [
                'success' => true,
                'duplicate' => true,
                'description_sent' => true,
                'message' => 'Werkbeschrijving was al verstuurd naar Car-Pass',
            ];
        }
        if ($activities === []) {
            return ['success' => false, 'error' => 'Minstens één activiteit is verplicht'];
        }
        $jobDescriptions = array_values(array_filter(
            array_map(static fn(mixed $d): string => trim((string) $d), $jobDescriptions),
            static fn(string $d): bool => $d !== ''
        ));
        if ($jobDescriptions === []) {
            return ['success' => false, 'error' => 'Minstens één werkbeschrijving is verplicht'];
        }
        $mapper = new CarPassActivityMapper();
        foreach ($activities as $activity) {
            $main = is_array($activity)
                ? (string) ($activity['mainActivity'] ?? $activity['main'] ?? $activity['code'] ?? '')
                : '';
            if (!$mapper->isValidCode($main)) {
                return ['success' => false, 'error' => "Onbekende Car-Pass activiteit: {$main}"];
            }
        }

        $descriptionText = mb_substr(implode(' ', $jobDescriptions), 0, 1000);
        if (!empty($settings['mock_mode'])) {
            Database::execute(
                'UPDATE carpass_observations SET description_sent = 1, work_description = ?,'
                . ' activities_json = ?, error_message = NULL WHERE id = ?',
                [$descriptionText, json_encode($activities), (int) $observation['id']]
            );
            return [
                'success' => true,
                'description_sent' => true,
                'message' => 'Werkbeschrijving verstuurd naar Car-Pass (mock)',
            ];
        }

        $formattedActivities = [];
        foreach ($activities as $activity) {
            $formattedActivities[] = [
                'mainActivity' => $activity['mainActivity']
                    ?? $activity['main'] ?? $activity['code'] ?? 'REPAIR_ADJUST',
                'subActivity' => $activity['subActivity']
                    ?? $activity['sub'] ?? 'OTHER',
            ];
        }
        $payload = [
            'activities' => $formattedActivities,
            'jobDescriptions' => array_map(
                static fn(string $desc): string => mb_substr(trim($desc), 0, 500),
                $jobDescriptions
            ),
        ];
        $response = $this->carpassRequest(
            'POST',
            "/observation/{$requestGuid}/description",
            $payload
        );
        if (isset($response['success']) && $response['success'] === false) {
            Database::execute(
                'UPDATE carpass_observations SET error_message = ? WHERE id = ?',
                [
                    (string) ($response['error'] ?? 'Werkbeschrijving versturen mislukt'),
                    (int) $observation['id'],
                ]
            );
            return $response;
        }

        Database::execute(
            'UPDATE carpass_observations SET description_sent = 1, work_description = ?,'
            . ' activities_json = ?, error_message = NULL WHERE id = ?',
            [$descriptionText, json_encode($activities), (int) $observation['id']]
        );
        return [
            'success' => true,
            'description_sent' => true,
            'message' => 'Werkbeschrijving verstuurd naar Car-Pass',
        ];
    }

    /**
     * Submit correction for an observation with ISSUE status
     */
    public function submitCorrection(string $requestGuid, array $correctionData): array
    {
        \GaragePro\Config\DemoMode::assertNotDemo('Car-Pass');
        $settings = $this->getSettings();
        if (empty($settings['is_active'])) {
            return ['success' => false, 'error' => 'Car-Pass integratie is niet actief'];
        }

        $correctedMileage = (int) ($correctionData['odometerReading'] ?? 0);
        if ($correctedMileage <= 0 || $correctedMileage > self::MAX_MILEAGE) {
            return [
                'success' => false,
                'error' => 'Kilometerstand in de correctie is ongeldig',
                'code' => 'VALIDATION_ERROR',
            ];
        }
        $enterprise = BelgianInvoice::enterpriseNumber(
            (string) ($settings['enterprise_number'] ?? '')
        );
        if ($enterprise === null) {
            return [
                'success' => false,
                'error' => 'Car-Pass ondernemingsnummer ontbreekt of is ongeldig'
                    . ' — controleer de Car-Pass-instellingen',
                'code' => 'VALIDATION_ERROR',
            ];
        }
        $payload = [
            'odometerReading' => $correctedMileage,
            'odometerReadingDate' => $correctionData['odometerReadingDate'] ?? date('Y-m-d'),
            'observationType' => 'REPAIR_MAINTENANCE_SERVICE',
            'enterpriseOrganisation' => $enterprise,
            'enteredOrganisation' => BelgianInvoice::enterpriseNumber(
                (string) ($settings['entered_organisation'] ?? '')
            ) ?? $enterprise,
        ];

        $identification = self::identification(
            isset($correctionData['vin']) && is_scalar($correctionData['vin'])
                ? (string) $correctionData['vin'] : null,
            isset($correctionData['licensePlate']) && is_scalar($correctionData['licensePlate'])
                ? (string) $correctionData['licensePlate'] : null
        );
        if (!$identification['ok']) {
            return [
                'success' => false,
                'error' => $identification['error'],
                'code' => 'VALIDATION_ERROR',
            ];
        }
        $payload = array_merge($payload, $identification['payload']);

        $response = !empty($settings['mock_mode'])
            ? ['data' => ['requestGuid' => $requestGuid], 'mock' => true]
            : $this->carpassRequest(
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
        \GaragePro\Config\DemoMode::assertNotDemo('Car-Pass');
        $settings = $this->getSettings();
        if (empty($settings['is_active'])) {
            return ['success' => false, 'error' => 'Car-Pass integratie is niet actief'];
        }

        $response = !empty($settings['mock_mode'])
            ? ['data' => ['requestGuid' => $requestGuid], 'mock' => true]
            : $this->carpassRequest(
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
        \GaragePro\Config\DemoMode::assertNotDemo('Car-Pass');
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
        if (\GaragePro\Config\DemoMode::enabled()) {
            return ['success' => true, 'activities' => $this->getDefaultActivities()];
        }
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


    // ── Queue / retry / standaardtermen (v39) ─────────────────────────

    /** Standaardtermen voor de werkbeschrijving (frontend-dropdown). */
    public function standardTerms(): array
    {
        $mapper = new CarPassActivityMapper();
        return [
            'success' => true,
            'activities' => array_map(static fn(array $a): array => [
                'main_activity' => $a['code'],
                'sub_activity' => $a['sub'],
                'label_nl' => $a['label'],
            ], $mapper->getAllActivities()),
            'templates' => [
                'Periodiek onderhoud uitgevoerd',
                'Remmen vervangen',
                'Banden vervangen',
                'Diagnose en herstelling uitgevoerd',
                'Keuring voorbereid en uitgevoerd',
            ],
        ];
    }

    /**
     * Zet een Car-Pass-melding klaar (queued + job) of geef de
     * bestaande actieve melding terug. Idempotent en race-veilig
     * (GP-069): de werkbon-rij wordt gelockt en de database bewaakt
     * met een unieke sleutel dat er hoogstens één actieve observatie
     * per werkbon bestaat (migratie v50).
     *
     * Expliciete body {mileage, work_description} wint; zonder body
     * bouwt de service km/beschrijving uit werkbon + lijnen.
     *
     * @return array<string, mixed>
     */
    public function queueForWorkorder(
        int $workorderId,
        bool $forceRetry = false,
        ?int $overrideMileage = null,
        ?string $overrideDescription = null
    ): array {
        \GaragePro\Config\DemoMode::assertNotDemo('Car-Pass');
        $settings = $this->getSettings();

        $ownTx = !Database::inTransaction();
        if ($ownTx) {
            Database::beginTransaction();
        }
        try {
            // Serialiseer gelijktijdige queue/retry/submit-aanmaken
            // voor dezelfde werkbon.
            $locked = Database::fetchOne(
                'SELECT id FROM workorders WHERE id = ? FOR UPDATE',
                [$workorderId]
            );
            if (!$locked) {
                if ($ownTx) {
                    Database::rollback();
                }
                return [
                    'success' => false,
                    'error' => 'Werkorder niet gevonden',
                    'code' => 'NOT_FOUND',
                ];
            }
            $workorder = $this->fetchWorkorder($workorderId);
            $latest = $this->latestObservation($workorderId);
            $status = $latest ? (string) $latest['status'] : null;

            if ($latest && in_array($status, self::ACTIVE_STATUSES, true)) {
                if ($ownTx) {
                    Database::commit();
                }
                return $this->duplicateResult($latest) + [
                    'vin' => $latest['vin'],
                    'license_plate' => $latest['license_plate'],
                    'identification' => !empty($latest['vin']) ? 'vin' : 'license_plate',
                ];
            }
            if (empty($settings['is_active'])) {
                if ($ownTx) {
                    Database::rollback();
                }
                return [
                    'success' => false,
                    'error' => 'Car-Pass integratie is niet actief',
                    'code' => 'VALIDATION_ERROR',
                ];
            }
            if ($latest && in_array($status, ['issue', 'rejected'], true) && !$forceRetry) {
                if ($ownTx) {
                    Database::rollback();
                }
                return [
                    'success' => false,
                    'error' => 'Car-Pass meldt een probleem met deze observatie;'
                        . ' corrigeer of probeer opnieuw via de werkbon',
                    'code' => 'CARPASS_ISSUE',
                    'observation_id' => (int) $latest['id'],
                    'status' => $status,
                ];
            }

            // Mislukte rij hergebruiken met oorspronkelijke data;
            // nieuwe melding uit expliciete body of werkbon+lijnen.
            $reuse = $latest && in_array($status, self::RETRYABLE_STATUSES, true);
            $data = $reuse
                ? self::resolveRetryData($latest, $overrideMileage, $overrideDescription)
                : $this->prepareNewData($workorder, $overrideMileage, $overrideDescription);
            $error = $this->validateForSend($workorder, $data['mileage'], $settings);
            if ($error !== null) {
                if ($ownTx) {
                    Database::rollback();
                }
                return $error + ['code' => 'VALIDATION_ERROR'];
            }
            $identification = self::identification(
                $workorder['vin'] ?? null,
                $workorder['license_plate'] ?? null
            );
            $queuedPayload = array_merge([
                'odometerReading' => $data['mileage'],
                'odometerReadingDate' => $data['odometer_reading_date'],
                'observationType' => 'REPAIR_MAINTENANCE_SERVICE',
            ], $identification['payload']);

            if ($reuse) {
                Database::execute(
                    "UPDATE carpass_observations SET status = 'queued', queued_at = NOW(),"
                    . ' request_guid = NULL, carpass_status = NULL, issue_type = NULL,'
                    . ' issue_description = NULL, description_sent = 0, error_message = NULL,'
                    . ' vehicle_id = ?, vin = ?, license_plate = ?, odometer_reading = ?,'
                    . ' odometer_reading_date = ?, work_description = ?, activities_json = ?,'
                    . ' request_data = ? WHERE id = ?',
                    [
                        $workorder['vid'] ?? null,
                        $identification['vin'],
                        $identification['license_plate'],
                        $data['mileage'],
                        $data['odometer_reading_date'],
                        $data['work_description'],
                        json_encode($data['activities']),
                        json_encode($queuedPayload),
                        (int) $latest['id'],
                    ]
                );
                $observationId = (int) $latest['id'];
            } else {
                Database::execute(
                    'INSERT INTO carpass_observations'
                    . ' (workorder_id, vehicle_id, vin, license_plate, odometer_reading,'
                    . ' odometer_reading_date, observation_type, status, attempts,'
                    . ' queued_at, work_description, activities_json, request_data)'
                    . " VALUES (?, ?, ?, ?, ?, ?, 'REPAIR_MAINTENANCE_SERVICE', 'queued', 0,"
                    . ' NOW(), ?, ?, ?)',
                    [
                        $workorderId,
                        $workorder['vid'] ?? null,
                        $identification['vin'],
                        $identification['license_plate'],
                        $data['mileage'],
                        $data['odometer_reading_date'],
                        $data['work_description'],
                        json_encode($data['activities']),
                        json_encode($queuedPayload),
                    ]
                );
                $observationId = (int) Database::lastInsertId();
            }
            Database::execute(
                "UPDATE workorders SET carpass_status = 'queued', km_out = ? WHERE id = ?",
                [$data['mileage'], $workorderId]
            );
            $jobId = JobQueue::dispatch(new \GaragePro\Jobs\SubmitCarPassJob($workorderId));
            if ($ownTx) {
                Database::commit();
                $ownTx = false;
            }
        } catch (\Throwable $e) {
            if ($ownTx) {
                Database::rollback();
            }
            // Unieke sleutel geraakt door een gelijktijdige aanvraag:
            // geef de bestaande actieve observatie terug.
            $latest = $this->latestObservation($workorderId);
            if (
                $latest
                && in_array((string) $latest['status'], self::ACTIVE_STATUSES, true)
                && $this->isDuplicateKeyError($e)
            ) {
                return $this->duplicateResult($latest);
            }
            throw $e;
        }

        return [
            'success' => true,
            'status' => 'queued',
            'status_label' => self::statusLabel('queued'),
            'observation_id' => $observationId,
            'job_id' => $jobId,
            'duplicate' => false,
            'odometer_reading' => $data['mileage'],
            'odometer_reading_date' => $data['odometer_reading_date'],
            'work_description' => $data['work_description'],
            'activities' => $data['activities'],
            'vin' => $identification['vin'],
            'license_plate' => $identification['license_plate'],
            'identification' => $identification['identification'],
            'vin_check_digit_valid' => $identification['vin'] !== null
                ? Vin::checkDigitValid($identification['vin']) : null,
        ];
    }

    /**
     * Opnieuw proberen na failed/issue/rejected, of een vastgelopen
     * melding hervatten. Dubbele retries maken nooit een tweede rij
     * of tweede melding: dezelfde observatie wordt hergebruikt met
     * de oorspronkelijke km/datum/beschrijving (expliciete body mag
     * corrigeren) en attempts blijft behouden (GP-069).
     *
     * @return array<string, mixed>
     */
    public function retryForWorkorder(
        int $workorderId,
        ?int $overrideMileage = null,
        ?string $overrideDescription = null
    ): array {
        \GaragePro\Config\DemoMode::assertNotDemo('Car-Pass');
        $latest = $this->latestObservation($workorderId);
        if (!$latest) {
            return [
                'success' => false,
                'error' => 'Alleen een mislukte Car-Pass observatie kan opnieuw'
                    . ' geprobeerd worden',
                'code' => 'VALIDATION_ERROR',
            ];
        }
        $status = (string) $latest['status'];
        if (in_array($status, self::RETRYABLE_STATUSES, true)) {
            $resolved = self::resolveRetryData($latest, $overrideMileage, $overrideDescription);
            $outcome = $this->queueForWorkorder(
                $workorderId,
                true,
                $resolved['mileage'],
                $resolved['work_description']
            );
            if (!empty($outcome['success'])) {
                $outcome['attempts'] = (int) ($latest['attempts'] ?? 0);
            }
            return $outcome;
        }
        if (in_array($status, self::ACTIVE_STATUSES, true)) {
            // Al bezig/verstuurd: idempotent teruggeven. Alleen een
            // vastgelopen queue of ontbrekende werkbeschrijving wordt
            // hervat met een nieuwe job (de claim voorkomt dubbel
            // versturen als er toch nog een job loopt).
            $descriptionPending = empty($latest['description_sent'])
                && !empty($latest['request_guid'])
                && !in_array($status, ['processed', 'confirmed'], true);
            $needsResume = $status === 'queued'
                || ($status === 'sending' && $this->isStaleSending($latest))
                || $descriptionPending;
            $result = $this->duplicateResult($latest);
            $result['description_pending'] = $descriptionPending;
            if ($needsResume) {
                $result['job_id'] = JobQueue::dispatch(
                    new \GaragePro\Jobs\SubmitCarPassJob($workorderId)
                );
                $result['resumed'] = true;
                $result['message'] = 'Car-Pass-melding wordt hervat'
                    . ' — status: ' . self::statusLabel($status);
            }
            return $result;
        }
        return [
            'success' => false,
            'error' => 'Alleen een mislukte Car-Pass observatie kan opnieuw'
                . ' geprobeerd worden',
            'code' => 'VALIDATION_ERROR',
        ];
    }

    /** Automatisch klaarzetten bij afronden werkbon (nooit fataal). */
    public function queueIfAutoEnabled(int $workorderId): ?array
    {
        try {
            if (\GaragePro\Config\DemoMode::enabled()) {
                return null;
            }
            $settings = $this->getSettings();
            if (empty($settings['is_active']) || empty($settings['auto_submit'])) {
                return null;
            }
            $outcome = $this->queueForWorkorder($workorderId);
            if (empty($outcome['success'])) {
                error_log(
                    "[CarPass] auto-queue WO#{$workorderId} geweigerd: "
                    . (string) ($outcome['error'] ?? 'onbekende fout')
                );
            }
            return $outcome;
        } catch (\Throwable $e) {
            error_log("[CarPass] auto-queue WO#{$workorderId} mislukt: {$e->getMessage()}");
            return null;
        }
    }

    /**
     * Laatste observatie-status voor een werkorder (frontend-badge
     * en werkbon-detail voor de garagehouder).
     *
     * @return array<string, mixed>
     */
    public function workorderStatus(int $workorderId): array
    {
        $latest = $this->latestObservation($workorderId);
        if (!$latest) {
            return [
                'success' => true,
                'workorder_id' => $workorderId,
                'status' => null,
                'status_label' => self::statusLabel(null),
                'description_pending' => false,
                'observation' => null,
            ];
        }
        $status = (string) $latest['status'];
        if ($status === 'error') {
            $status = 'failed';
        }
        $descriptionPending = empty($latest['description_sent'])
            && !empty($latest['request_guid'])
            && in_array(
                $status,
                ['submitted', 'ongoing', 'reviewing', 'waiting_div', 'corrected'],
                true
            );
        $activities = json_decode((string) ($latest['activities_json'] ?? '[]'), true);
        return [
            'success' => true,
            'workorder_id' => $workorderId,
            'status' => $status,
            'status_label' => self::statusLabel($status),
            'description_pending' => $descriptionPending,
            'observation' => [
                'id' => (int) $latest['id'],
                'request_guid' => $latest['request_guid'],
                'vin' => $latest['vin'],
                'license_plate' => $latest['license_plate'],
                'odometer_reading' => $latest['odometer_reading'] !== null
                    ? (int) $latest['odometer_reading'] : null,
                'odometer_reading_date' => $latest['odometer_reading_date'] ?? null,
                'attempts' => (int) ($latest['attempts'] ?? 0),
                'queued_at' => $latest['queued_at'] ?? null,
                'last_attempt_at' => $latest['last_attempt_at'] ?? null,
                'carpass_status' => $latest['carpass_status'] ?? null,
                'status_label' => self::statusLabel($status),
                'description_sent' => (bool) ($latest['description_sent'] ?? false),
                'description_pending' => $descriptionPending,
                'work_description' => $latest['work_description'] ?? null,
                'activities' => is_array($activities) ? $activities : [],
                'error' => $latest['error_message'] ?? null,
            ],
        ];
    }

    /**
     * Test connection to Car-Pass API
     */
    public function testConnection(): array
    {
        \GaragePro\Config\DemoMode::assertNotDemo('Car-Pass');
        $settings = $this->getSettings();
        if (!empty($settings['mock_mode'])) {
            $enterprise = BelgianInvoice::enterpriseNumber(
                (string) ($settings['enterprise_number'] ?? '')
            );
            if ($enterprise === null) {
                return [
                    'success' => false,
                    'error' => 'Mock-modus actief, maar het ondernemingsnummer'
                        . ' ontbreekt of is ongeldig — vul het in bij de'
                        . ' Car-Pass-instellingen',
                ];
            }
            return [
                'success' => true,
                'message' => 'Mock-modus actief (demo/test, geen echt Car-Pass-verkeer)',
                'api_url' => 'mock',
            ];
        }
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
                curl_setopt($ch, CURLOPT_POSTFIELDS, (string) json_encode($data));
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
     * Log API-aanvraag voor debugging, met dataminimalisatie en
     * bewaartermijn (GP-069): geen VIN/nummerplaat/ondernemings-
     * nummer/guid in de log, entries ouder dan 30 dagen worden bij
     * elke schrijfactie verwijderd.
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
        $logFile = $logDir . '/carpass.log';

        $responseText = '(empty)';
        if (is_string($response) && $response !== '') {
            $decoded = json_decode($response, true);
            $responseText = is_array($decoded)
                ? (string) json_encode(self::redactLogData($decoded))
                : '(niet-JSON antwoord, ' . strlen($response) . ' bytes)';
        }
        $logEntry = sprintf(
            "[%s] %s %s → HTTP %d\nRequest: %s\nResponse: %s\n---\n",
            date('Y-m-d H:i:s'),
            $method,
            self::redactLogEndpoint($endpoint),
            $httpCode,
            $data ? (string) json_encode(self::redactLogData($data)) : '(none)',
            mb_substr($responseText, 0, 2000)
        );

        $existing = '';
        if (is_file($logFile)) {
            $size = (int) filesize($logFile);
            if ($size > 5_000_000) {
                // Alleen de staart bewaren; prune verwijdert daarna
                // alles ouder dan de bewaartermijn.
                $handle = fopen($logFile, 'rb');
                if ($handle !== false) {
                    fseek($handle, -1_000_000, SEEK_END);
                    $existing = (string) stream_get_contents($handle);
                    fclose($handle);
                }
            } else {
                $existing = (string) file_get_contents($logFile);
            }
        }
        $pruned = self::pruneLogContent(
            $existing,
            time() - self::LOG_RETENTION_DAYS * 86400
        );
        file_put_contents($logFile, $pruned . $logEntry, LOCK_EX);
    }

    // ────────────────────────────────────────────────────────────────────
    //  Helpers
    // ────────────────────────────────────────────────────────────────────

    // ── Validatie / idempotentie-helpers (GP-068/GP-069) ─────────────

    /**
     * Controleer of een melding verstuurd mag worden: werkbon moet
     * afgerond zijn, km-stand plausibel en het ondernemingsnummer
     * (enterprise) geldig. Geeft een Nederlandse foutmelding voor de
     * garagehouder terug, of null als alles klopt.
     *
     * @param array<string, mixed> $workorder
     * @param array<string, mixed> $settings
     */
    public static function submissionError(
        array $workorder,
        ?int $mileage,
        array $settings
    ): ?string {
        $woStatus = strtoupper((string) ($workorder['status'] ?? ''));
        if (!in_array($woStatus, ['COMPLETED', 'INVOICED', 'DELIVERED'], true)) {
            return 'Werkbon moet eerst afgerond zijn voor de Car-Pass-melding'
                . " (huidige status: {$woStatus})";
        }
        if ($mileage === null || $mileage <= 0) {
            return 'Kilometerstand is 0 — vul eerst de juiste km-stand in';
        }
        if ($mileage > self::MAX_MILEAGE) {
            return "Kilometerstand {$mileage} is onwaarschijnlijk hoog"
                . ' — controleer op een typefout';
        }
        $kmIn = (int) ($workorder['km_in'] ?? 0);
        if ($kmIn > 0 && $mileage < $kmIn) {
            return "Kilometerstand {$mileage} is lager dan de km-in"
                . " ({$kmIn}) op de werkbon — controleer de stand";
        }
        $enterprise = BelgianInvoice::enterpriseNumber(
            (string) ($settings['enterprise_number'] ?? '')
        );
        if ($enterprise === null) {
            return 'Car-Pass ondernemingsnummer ontbreekt of is ongeldig'
                . ' — vul een geldig Belgisch ondernemingsnummer in'
                . ' bij de Car-Pass-instellingen';
        }
        $entered = trim((string) ($settings['entered_organisation'] ?? ''));
        if ($entered !== '' && BelgianInvoice::enterpriseNumber($entered) === null) {
            return 'Car-Pass ondernemingsnummer (entered organisation)'
                . ' is ongeldig — controleer de Car-Pass-instellingen';
        }
        return null;
    }

    /**
     * Werkbeschrijving: expliciete tekst wint, anders werkbontekst
     * + werklijnen, anders een eerlijke standaardtekst (nooit leeg).
     *
     * @param array<int, mixed> $lineDescriptions
     */
    public static function buildWorkDescription(
        ?string $explicit,
        ?string $workorderDescription,
        array $lineDescriptions
    ): string {
        $explicit = trim((string) $explicit);
        if ($explicit !== '') {
            return mb_substr($explicit, 0, 1000);
        }
        $parts = [];
        $workorderDescription = trim((string) $workorderDescription);
        if ($workorderDescription !== '') {
            $parts[] = $workorderDescription;
        }
        foreach ($lineDescriptions as $line) {
            $line = trim((string) $line);
            if ($line !== '' && !in_array($line, $parts, true)) {
                $parts[] = $line;
            }
        }
        $description = trim(implode('; ', $parts));
        if ($description === '') {
            $description = 'Onderhoud/herstelling uitgevoerd';
        }
        return mb_substr($description, 0, 1000);
    }

    /**
     * Retry-data: oorspronkelijke km/datum/beschrijving/activiteiten
     * van de bestaande observatie, tenzij de garagehouder expliciet
     * een correctie meegeeft. De afleesdatum wordt nooit herberekend.
     *
     * @param array<string, mixed> $latest
     * @return array{mileage: ?int, odometer_reading_date: ?string,
     *               work_description: string, activities: array<int, mixed>}
     */
    public static function resolveRetryData(
        array $latest,
        ?int $overrideMileage,
        ?string $overrideDescription
    ): array {
        $mileage = $overrideMileage
            ?? (isset($latest['odometer_reading'])
                ? (int) $latest['odometer_reading'] : null);
        $description = trim((string) $overrideDescription);
        if ($description !== '') {
            $description = mb_substr($description, 0, 1000);
            $activities = (new CarPassActivityMapper())->map($description);
        } else {
            $description = trim((string) ($latest['work_description'] ?? ''));
            if ($description === '') {
                $description = self::buildWorkDescription(null, null, []);
            }
            $activities = json_decode((string) ($latest['activities_json'] ?? '[]'), true);
            if (!is_array($activities) || $activities === []) {
                $activities = (new CarPassActivityMapper())->map($description);
            }
        }
        $date = $latest['odometer_reading_date'] ?? null;
        return [
            'mileage' => $mileage,
            'odometer_reading_date' => is_string($date) && $date !== '' ? $date : null,
            'work_description' => $description,
            'activities' => $activities,
        ];
    }

    /**
     * Gesimuleerde Car-Pass-status in mock-modus: zolang de
     * werkbeschrijving niet verstuurd is vraagt Car-Pass erom
     * (ONGOING), daarna is de observatie verwerkt (PROCESSED).
     *
     * @param array<string, mixed> $observation
     * @return array{status: string, descriptionToBeSent: bool, local_status: string}
     */
    public static function mockStatus(array $observation): array
    {
        if (!empty($observation['description_sent'])) {
            return [
                'status' => 'PROCESSED',
                'descriptionToBeSent' => false,
                'local_status' => 'processed',
            ];
        }
        return [
            'status' => 'ONGOING',
            'descriptionToBeSent' => true,
            'local_status' => 'ongoing',
        ];
    }

    /** Nederlandse status voor de garagehouder. */
    public static function statusLabel(?string $status): string
    {
        return match (strtolower((string) $status)) {
            'queued', 'pending' => 'in wachtrij',
            'sending' => 'wordt verstuurd',
            'submitted', 'sent' => 'doorgestuurd',
            'ongoing', 'reviewing', 'waiting_div' => 'in verwerking bij Car-Pass',
            'processed' => 'verwerkt',
            'confirmed', 'delivered', 'ok' => 'bevestigd',
            'corrected' => 'gecorrigeerd',
            'issue' => 'probleem — actie nodig',
            'rejected' => 'geweigerd',
            'failed', 'error' => 'mislukt',
            'superseded' => 'vervangen door nieuwere melding',
            default => 'nog niet doorgestuurd',
        };
    }

    /**
     * Dataminimalisatie voor carpass.log (GP-069): VIN, nummerplaat,
     * ondernemingsnummer en guid worden nooit gelogd.
     */
    public static function redactLogData(mixed $data): mixed
    {
        if (!is_array($data)) {
            return $data;
        }
        $sensitive = [
            'vin', 'licenseplate', 'license_plate', 'enterpriseorganisation',
            'enteredorganisation', 'enterprise_number', 'requestguid',
            'request_guid', 'username', 'password',
        ];
        $out = [];
        foreach ($data as $key => $value) {
            if (in_array(strtolower((string) $key), $sensitive, true)) {
                $out[$key] = '***';
            } elseif (is_array($value)) {
                $out[$key] = self::redactLogData($value);
            } else {
                $out[$key] = $value;
            }
        }
        return $out;
    }

    /** Guid in een endpoint-pad redigeren voor de log. */
    public static function redactLogEndpoint(string $endpoint): string
    {
        return (string) preg_replace(
            '#(/observation/)[^/]+#',
            '$1***',
            $endpoint
        );
    }

    /**
     * Bewaartermijn carpass.log: entries ouder dan de cutoff
     * (standaard 30 dagen) worden verwijderd.
     */
    public static function pruneLogContent(string $content, int $cutoffTimestamp): string
    {
        $entries = preg_split("/\n---\n/", $content) ?: [];
        $kept = [];
        foreach ($entries as $entry) {
            $entry = trim($entry);
            if ($entry === '') {
                continue;
            }
            if (preg_match('/^\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\]/', $entry, $m) !== 1) {
                continue;
            }
            $timestamp = strtotime($m[1]);
            if ($timestamp !== false && $timestamp >= $cutoffTimestamp) {
                $kept[] = $entry;
            }
        }
        return $kept === [] ? '' : implode("\n---\n", $kept) . "\n---\n";
    }

    /** @return array<string, mixed>|null */
    private function fetchWorkorder(int $workorderId): ?array
    {
        return Database::fetchOne(
            'SELECT w.*, v.vin, v.license_plate, v.mileage, v.id AS vid'
            . ' FROM workorders w LEFT JOIN vehicles v ON v.id = w.vehicle_id'
            . ' WHERE w.id = ?',
            [$workorderId]
        );
    }

    /** @return array<string, mixed>|null */
    private function latestObservation(int $workorderId): ?array
    {
        return Database::fetchOne(
            'SELECT * FROM carpass_observations WHERE workorder_id = ?'
            . ' ORDER BY id DESC LIMIT 1',
            [$workorderId]
        );
    }

    /**
     * Validatie vóór verzending/klaarzetten als resultaat-array.
     *
     * @param array<string, mixed> $workorder
     * @param array<string, mixed> $settings
     * @return array<string, mixed>|null
     */
    private function validateForSend(array $workorder, ?int $mileage, array $settings): ?array
    {
        $identification = self::identification(
            $workorder['vin'] ?? null,
            $workorder['license_plate'] ?? null
        );
        if (!$identification['ok']) {
            return [
                'success' => false,
                'error' => $identification['error'],
                'code' => 'VALIDATION_ERROR',
            ];
        }
        $error = self::submissionError($workorder, $mileage, $settings);
        if ($error !== null) {
            return [
                'success' => false,
                'error' => $error,
                'code' => 'VALIDATION_ERROR',
            ];
        }
        return null;
    }

    /**
     * Data voor een nieuwe melding: expliciete body wint, anders
     * km-in/voertuigstand en werkbontekst + werklijnen.
     *
     * @param array<string, mixed> $workorder
     * @return array{mileage: ?int, odometer_reading_date: string,
     *               work_description: string, activities: array<int, mixed>}
     */
    private function prepareNewData(
        array $workorder,
        ?int $overrideMileage,
        ?string $overrideDescription
    ): array {
        $mileage = $overrideMileage
            ?? (((int) ($workorder['km_out'] ?? 0)) > 0 ? (int) $workorder['km_out'] : null)
            ?? (((int) ($workorder['km_in'] ?? 0)) > 0 ? (int) $workorder['km_in'] : null)
            ?? (((int) ($workorder['mileage'] ?? 0)) > 0 ? (int) $workorder['mileage'] : null);
        $lineDescriptions = [];
        try {
            $rows = Database::fetchAll(
                'SELECT description FROM workorder_lines WHERE workorder_id = ? ORDER BY id',
                [(int) $workorder['id']]
            );
            $lineDescriptions = array_column($rows, 'description');
        } catch (\Throwable) {
            $lineDescriptions = [];
        }
        $description = self::buildWorkDescription(
            $overrideDescription,
            isset($workorder['description']) ? (string) $workorder['description'] : null,
            $lineDescriptions
        );
        $readingDate = date('Y-m-d');
        $completedDate = $workorder['completed_date'] ?? null;
        if (
            is_string($completedDate)
            && preg_match('/^\d{4}-\d{2}-\d{2}/', $completedDate) === 1
            && substr($completedDate, 0, 10) <= $readingDate
        ) {
            $readingDate = substr($completedDate, 0, 10);
        }
        return [
            'mileage' => $mileage,
            'odometer_reading_date' => $readingDate,
            'work_description' => $description,
            'activities' => (new CarPassActivityMapper())->map($description),
        ];
    }

    /**
     * Nieuwe observatierij aanmaken onder werkbon-lock. Geeft null
     * als een gelijktijdige aanvraag al een actieve rij maakte.
     *
     * @param array<string, mixed> $workorder
     * @param array<string, mixed> $identification
     * @param array{mileage: ?int, odometer_reading_date: ?string,
     *              work_description: string, activities: array<int, mixed>} $data
     * @return array<string, mixed>|null
     */
    private function insertObservationLocked(
        array $workorder,
        array $identification,
        array $data,
        string $status,
        int $attempts,
        bool $dispatchJob
    ): ?array {
        $workorderId = (int) $workorder['id'];
        $ownTx = !Database::inTransaction();
        if ($ownTx) {
            Database::beginTransaction();
        }
        try {
            Database::fetchOne(
                'SELECT id FROM workorders WHERE id = ? FOR UPDATE',
                [$workorderId]
            );
            $latest = $this->latestObservation($workorderId);
            if (
                $latest
                && in_array((string) $latest['status'], self::ACTIVE_STATUSES, true)
            ) {
                if ($ownTx) {
                    Database::commit();
                }
                return null;
            }
            Database::execute(
                'INSERT INTO carpass_observations'
                . ' (workorder_id, vehicle_id, vin, license_plate, odometer_reading,'
                . ' odometer_reading_date, observation_type, status, attempts,'
                . ' queued_at, last_attempt_at, work_description, activities_json)'
                . " VALUES (?, ?, ?, ?, ?, ?, 'REPAIR_MAINTENANCE_SERVICE', ?, ?,"
                . ' NOW(), NOW(), ?, ?)',
                [
                    $workorderId,
                    $workorder['vid'] ?? null,
                    $identification['vin'],
                    $identification['license_plate'],
                    $data['mileage'],
                    $data['odometer_reading_date'] ?: date('Y-m-d'),
                    $status,
                    $attempts,
                    $data['work_description'],
                    json_encode($data['activities']),
                ]
            );
            $observationId = (int) Database::lastInsertId();
            if ($dispatchJob) {
                JobQueue::dispatch(new \GaragePro\Jobs\SubmitCarPassJob($workorderId));
            }
            if ($ownTx) {
                Database::commit();
                $ownTx = false;
            }
        } catch (\Throwable $e) {
            if ($ownTx) {
                Database::rollback();
            }
            if ($this->isDuplicateKeyError($e)) {
                return null;
            }
            throw $e;
        }
        return $this->latestObservation($workorderId)
            ?? ['id' => $observationId, 'workorder_id' => $workorderId, 'status' => $status];
    }

    /**
     * Atomische claim: alleen wie de statusovergang wint verstuurt.
     *
     * @param array<string, mixed> $observation
     */
    private function claimObservation(array $observation): bool
    {
        $status = (string) $observation['status'];
        if ($status === 'sending') {
            // Vastgelopen verzending (>15 min) opnieuw claimen.
            $claim = Database::execute(
                "UPDATE carpass_observations SET attempts = attempts + 1,"
                . ' last_attempt_at = NOW() WHERE id = ?'
                . " AND status = 'sending'"
                . ' AND last_attempt_at < DATE_SUB(NOW(), INTERVAL 15 MINUTE)',
                [(int) $observation['id']]
            );
            return $claim->rowCount() > 0;
        }
        $claim = Database::execute(
            "UPDATE carpass_observations SET status = 'sending',"
            . ' attempts = attempts + 1, last_attempt_at = NOW()'
            . ' WHERE id = ? AND status = ?',
            [(int) $observation['id'], $status]
        );
        return $claim->rowCount() > 0;
    }

    /** @param array<string, mixed> $observation */
    private function isStaleSending(array $observation): bool
    {
        $lastAttempt = $observation['last_attempt_at'] ?? null;
        if (!is_string($lastAttempt) || $lastAttempt === '') {
            return true;
        }
        $timestamp = strtotime($lastAttempt . ' UTC');
        return $timestamp === false || $timestamp < time() - 900;
    }

    private function isDuplicateKeyError(\Throwable $e): bool
    {
        return str_contains($e->getMessage(), 'Duplicate entry')
            || str_contains($e->getMessage(), 'uq_carpass_active_workorder')
            || (string) $e->getCode() === '23000';
    }

    /**
     * Map Car-Pass API status to local enum
     */
    private function mapCarPassStatus(string $status): string
    {
        return match ($status) {
            'PROCESSED'       => 'processed',
            'ISSUE'           => 'issue',
            'ERROR'           => 'failed',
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
                'subActivity'  => $results[0]['sub'],
                'activities'   => $results,
            ];
        }

        return ['mainActivity' => 'REPAIR_ADJUST', 'subActivity' => 'OTHER', 'activities' => []];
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
                'sub_activity'  => $a['sub'],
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
