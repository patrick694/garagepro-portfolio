<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\Response;
use GaragePro\Services\CarPassService;

/**
 * CarPassController — handles Car-Pass km registration endpoints
 *
 * Endpoints:
 *   GET    /api/v1/carpass/settings              - Get Car-Pass configuration
 *   PUT    /api/v1/carpass/settings              - Update Car-Pass configuration
 *   POST   /api/v1/carpass/test                  - Test API connection
 *   POST   /api/v1/carpass/submit/{id}           - Submit observation for workorder
 *   GET    /api/v1/carpass/status/{guid}         - Check observation status
 *   POST   /api/v1/carpass/description/{guid}    - Submit work description
 *   POST   /api/v1/carpass/correction/{guid}     - Submit correction
 *   POST   /api/v1/carpass/confirm/{guid}        - Confirm observation
 *   GET    /api/v1/carpass/observations/{id}     - Get observations for workorder
 *   GET    /api/v1/carpass/activities             - Get activity list
 *   GET    /api/v1/carpass/vhr/{guid}            - Get Vehicle History Report
 */
class CarPassController extends Controller
{
    private CarPassService $carpass;

    public function __construct(?\GaragePro\Core\Request $request = null)
    {
        parent::__construct($request);
        $this->carpass = new CarPassService();
    }

    /**
     * GET /api/v1/carpass/settings
     */
    public function getSettings(): Response
    {
        $this->requirePermission('carpass', 'getSettings');

        $settings = $this->carpass->getSettings();

        // Mask password
        if (!empty($settings['password'])) {
            $settings['has_password'] = true;
            $settings['password_masked'] = '••••••••';
        } else {
            $settings['has_password'] = false;
            $settings['password_masked'] = '';
        }
        unset($settings['password']);

        return $this->success($settings);
    }

    /**
     * PUT /api/v1/carpass/settings
     */
    public function updateSettings(): Response
    {
        $this->requirePermission('carpass', 'updateSettings');

        $body = $this->request->getJson();
        if (
            $unknownError = $this->unknownFieldsError(
                $body,
                \GaragePro\Services\CarPassService::SETTINGS_FIELDS
            )
        ) {
            return $unknownError;
        }
        if (empty($body)) {
            return $this->error('Geen data ontvangen', 'VALIDATION_ERROR', [], 422);
        }
        foreach (['enterprise_number', 'entered_organisation'] as $field) {
            if (!array_key_exists($field, $body) || $body[$field] === null || $body[$field] === '') {
                continue;
            }
            if (
                !is_scalar($body[$field])
                || \GaragePro\Services\BelgianInvoice::enterpriseNumber((string) $body[$field]) === null
            ) {
                return $this->error(
                    'Ondernemingsnummer is ongeldig — vul een geldig Belgisch'
                    . ' ondernemingsnummer in (10 cijfers, eventueel met BE-prefix)',
                    'VALIDATION_ERROR',
                    [],
                    422
                );
            }
        }

        $result = $this->carpass->updateSettings($body);

        if ($result) {
            return $this->success(['message' => 'Car-Pass instellingen opgeslagen']);
        }

        return $this->error('Geen geldige velden om bij te werken', 'VALIDATION_ERROR', [], 422);
    }

    /**
     * POST /api/v1/carpass/test
     */
    public function testConnection(): Response
    {
        $this->requirePermission('carpass', 'testConnection');

        $result = $this->carpass->testConnection();

        if ($result['success']) {
            return $this->success($result);
        }

        return $this->error($result['error'] ?? 'Verbinding mislukt', 'CONNECTION_ERROR', [], 502);
    }

    /**
     * POST /api/v1/carpass/submit/{id}
     * Direct versturen via hetzelfde idempotente pad als de queue:
     * observatie + statuscontrole + werkbeschrijving (GP-068/069).
     * Body (optioneel): {mileage, work_description}; zonder body
     * bouwt de service km/beschrijving uit werkbon + lijnen.
     * Dubbele submit geeft de bestaande melding terug (duplicate).
     */
    public function submit(int $id): Response
    {
        $this->requirePermission('carpass', 'submit');
        $body = $this->queueBody();
        if ($body instanceof Response) {
            return $body;
        }
        $result = $this->carpass->submitObservation(
            $id,
            $body['mileage'],
            $body['work_description']
        );
        if ($result['success']) {
            return $this->success($result);
        }
        return $this->submitError($result);
    }

    /**
     * Foutmapping: validatie 422, al-bezig 409, upstream 502.
     *
     * @param array<string, mixed> $outcome
     */
    private function submitError(array $outcome): Response
    {
        $code = (string) ($outcome['code'] ?? 'SUBMIT_ERROR');
        if ($code === 'NOT_FOUND') {
            return $this->notFound((string) ($outcome['error'] ?? 'Niet gevonden'));
        }
        $httpStatus = match ($code) {
            'VALIDATION_ERROR', 'CARPASS_ISSUE' => 422,
            'ALREADY_SENDING' => 409,
            default => 502,
        };
        return $this->error(
            (string) ($outcome['error'] ?? 'Verzending mislukt'),
            $code,
            [],
            $httpStatus
        );
    }

    /**
     * GET /api/v1/carpass/status/{guid}
     * Check status of submitted observation
     */
    public function status(string $guid): Response
    {
        $this->requirePermission('carpass', 'status');

        $result = $this->carpass->checkStatus($guid);

        if ($result['success']) {
            return $this->success($result);
        }
        if (($result['code'] ?? '') === 'NOT_FOUND') {
            return $this->notFound('Car-Pass observatie niet gevonden');
        }

        return $this->error($result['error'] ?? 'Status ophalen mislukt', 'STATUS_ERROR', [], 502);
    }

    /**
     * POST /api/v1/carpass/description/{guid}
     * Submit work description for observation
     */
    public function submitDescription(string $guid): Response
    {
        $this->requirePermission('carpass', 'submitDescription');

        $body = $this->request->getJson();

        $activities = $body['activities'] ?? [];
        $jobDescriptions = $body['jobDescriptions'] ?? [];

        // Auto-detect activity from werkorder description if not provided
        if (empty($activities) && !empty($body['werkorderBeschrijving'])) {
            $activities = [$this->carpass->mapWerkorderToActivity($body['werkorderBeschrijving'])];
        }

        // Use werkorder description as job description if not provided
        if (empty($jobDescriptions) && !empty($body['werkorderBeschrijving'])) {
            $jobDescriptions = [mb_substr($body['werkorderBeschrijving'], 0, 500)];
        }

        $result = $this->carpass->submitDescription($guid, $activities, $jobDescriptions);

        if ($result['success']) {
            return $this->success($result);
        }
        if (($result['code'] ?? '') === 'NOT_FOUND') {
            return $this->notFound('Car-Pass observatie niet gevonden');
        }

        return $this->error($result['error'] ?? 'Beschrijving verzenden mislukt', 'DESCRIPTION_ERROR', [], 502);
    }

    /**
     * POST /api/v1/carpass/correction/{guid}
     * Submit correction for observation with ISSUE
     */
    public function correction(string $guid): Response
    {
        $this->requirePermission('carpass', 'correction');

        $body = $this->request->getJson();
        if (empty($body)) {
            return $this->error('Geen correctiedata ontvangen', 'VALIDATION_ERROR', [], 422);
        }

        $correction = $this->carpass->submitCorrection($guid, $body);

        if ($correction['success']) {
            return $this->success($correction);
        }
        if (($correction['code'] ?? '') === 'VALIDATION_ERROR') {
            $correctionError = (string) ($correction['error'] ?? 'Correctie ongeldig');
            return $this->error($correctionError, 'VALIDATION_ERROR', [], 422);
        }

        return $this->error($correction['error'] ?? 'Correctie mislukt', 'CORRECTION_ERROR', [], 502);
    }

    /**
     * POST /api/v1/carpass/confirm/{guid}
     * Confirm observation despite issues
     */
    public function confirm(string $guid): Response
    {
        $this->requirePermission('carpass', 'confirm');

        $result = $this->carpass->confirmObservation($guid);

        if ($result['success']) {
            return $this->success($result);
        }

        return $this->error($result['error'] ?? 'Bevestiging mislukt', 'CONFIRM_ERROR', [], 502);
    }

    /**
     * GET /api/v1/carpass/observations/{id}
     * Get all observations for a workorder
     */
    public function observations(int $id): Response
    {
        $this->requirePermission('carpass', 'observations');

        $result = $this->carpass->getObservations($id);
        return $this->success($result);
    }

    /**
     * GET /api/v1/carpass/activities
     * Get Car-Pass activity list
     */
    public function activities(): Response
    {
        $this->requirePermission('carpass', 'activities');

        $refresh = $this->request->getQuery('refresh') === '1';
        $result = $this->carpass->getActivities($refresh);

        return $this->success($result);
    }

    /**
     * GET /api/v1/carpass/vhr/{guid}
     * Get Vehicle History Report
     */
    public function vehicleHistory(string $guid): Response
    {
        $this->requirePermission('carpass', 'vehicleHistory');

        $language = $this->request->getQuery('language') ?? 'NL';
        $result = $this->carpass->getVehicleHistory($guid, $language);

        if ($result['success']) {
            return $this->success($result);
        }

        return $this->error($result['error'] ?? 'VHR ophalen mislukt', 'VHR_ERROR', [], 502);
    }

    /** GET /api/v1/carpass/standard-terms — standaardtermen werkbeschrijving. */
    public function standardTerms(): Response
    {
        $this->requirePermission('carpass', 'standardTerms');
        return $this->success($this->carpass->standardTerms());
    }

    /**
     * POST /api/v1/carpass/queue/{id} — klaarzetten (queued + job).
     * Optionele body: {mileage, work_description} vanuit de werkbon-UI;
     * zonder body bouwt de service km/beschrijving uit werkbon+lijnen.
     */
    public function queue(int $id): Response
    {
        $this->requirePermission('carpass', 'queue');
        $body = $this->queueBody();
        if ($body instanceof Response) {
            return $body;
        }
        $outcome = $this->carpass->queueForWorkorder($id, false, $body['mileage'], $body['work_description']);
        if ($outcome['success']) {
            return $this->success($outcome, 202);
        }
        return $this->queueError($outcome);
    }

    /** POST /api/v1/carpass/retry/{id} — opnieuw na failed/issue. */
    public function retry(int $id): Response
    {
        $this->requirePermission('carpass', 'retry');
        $body = $this->queueBody();
        if ($body instanceof Response) {
            return $body;
        }
        $outcome = $this->carpass->retryForWorkorder($id, $body['mileage'], $body['work_description']);
        if ($outcome['success']) {
            return $this->success($outcome, 202);
        }
        return $this->queueError($outcome);
    }

    /** GET /api/v1/carpass/workorder-status/{id} — laatste status. */
    public function workorderStatus(int $id): Response
    {
        $this->requirePermission('carpass', 'workorderStatus');
        return $this->success($this->carpass->workorderStatus($id));
    }

    /**
     * Valideer de optionele queue/retry-body.
     *
     * @return array{mileage: ?int, work_description: ?string}|Response
     */
    private function queueBody(): array|Response
    {
        $body = $this->request->getJson();
        if ($unknownError = $this->unknownFieldsError($body, ['mileage', 'work_description'])) {
            return $unknownError;
        }
        $mileage = null;
        if (array_key_exists('mileage', $body) && $body['mileage'] !== null) {
            $raw = $body['mileage'];
            $isWhole = is_int($raw)
                || (is_string($raw) && preg_match('/^\d+$/', trim($raw)) === 1);
            if (!$isWhole || (int) $raw <= 0) {
                return $this->error(
                    'mileage moet een positief geheel getal zijn',
                    'VALIDATION_ERROR',
                    [],
                    422
                );
            }
            $mileage = (int) $raw;
        }
        $description = null;
        if (array_key_exists('work_description', $body) && $body['work_description'] !== null) {
            if (!is_string($body['work_description']) || mb_strlen($body['work_description']) > 1000) {
                return $this->error(
                    'work_description moet tekst zijn (max 1000 tekens)',
                    'VALIDATION_ERROR',
                    [],
                    422
                );
            }
            $description = trim($body['work_description']) ?: null;
        }
        return ['mileage' => $mileage, 'work_description' => $description];
    }

    /** @param array<string, mixed> $outcome */
    private function queueError(array $outcome): Response
    {
        if (($outcome['code'] ?? '') === 'NOT_FOUND') {
            return $this->notFound('Werkorder niet gevonden');
        }
        return $this->error(
            (string) ($outcome['error'] ?? 'Klaarzetten mislukt'),
            (string) ($outcome['code'] ?? 'VALIDATION_ERROR'),
            [],
            422
        );
    }
}
