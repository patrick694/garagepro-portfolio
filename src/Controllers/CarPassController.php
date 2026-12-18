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
     * Submit km observation for a workorder
     * Body (optional): { "mileage": 123456 }
     */
    public function submit(int $id): Response
    {
        $this->requirePermission('carpass', 'submit');

        $body = $this->request->getJson();
        $overrideMileage = isset($body['mileage']) ? (int) $body['mileage'] : null;

        $result = $this->carpass->submitObservation($id, $overrideMileage);

        if ($result['success']) {
            return $this->success($result);
        }

        return $this->error($result['error'] ?? 'Verzending mislukt', 'SUBMIT_ERROR', [], 502);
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

        $result = $this->carpass->submitCorrection($guid, $body);

        if ($result['success']) {
            return $this->success($result);
        }

        return $this->error($result['error'] ?? 'Correctie mislukt', 'CORRECTION_ERROR', [], 502);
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
}
