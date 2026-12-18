<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\Response;
use GaragePro\Services\PeppolService;

/**
 * PeppolController — handles Peppol e-invoicing endpoints
 *
 * Endpoints:
 *   GET    /api/v1/peppol/settings       - Get Peppol configuration
 *   PUT    /api/v1/peppol/settings       - Update Peppol configuration
 *   POST   /api/v1/peppol/test           - Test Storecove connection
 *   POST   /api/v1/peppol/send/{id}      - Send invoice via Peppol
 *   GET    /api/v1/peppol/status/{id}    - Check delivery status
 *   GET    /api/v1/peppol/log/{id}       - Get transmission log
 */
class PeppolController extends Controller
{
    private PeppolService $peppol;

    public function __construct(?\GaragePro\Core\Request $request = null)
    {
        parent::__construct($request);
        $this->peppol = new PeppolService();
    }

    /**
     * GET /api/v1/peppol/settings
     * Returns current Peppol configuration (API key masked)
     */
    public function getSettings(): Response
    {
        $this->requirePermission('peppol', 'getSettings');

        $settings = $this->peppol->getSettings();

        // Mask API key for security
        if (!empty($settings['api_key'])) {
            $key = $settings['api_key'];
            $settings['api_key_masked'] = substr($key, 0, 8) . '...' . substr($key, -4);
            $settings['has_api_key'] = true;
        } else {
            $settings['api_key_masked'] = '';
            $settings['has_api_key'] = false;
        }
        unset($settings['api_key']); // Never expose full key

        $settings['is_configured'] = $this->peppol->isConfigured();

        return $this->success($settings);
    }

    /**
     * PUT /api/v1/peppol/settings
     * Update Peppol configuration
     */
    public function updateSettings(): Response
    {
        $this->requirePermission('peppol', 'updateSettings');

        $body = $this->request->getJson();
        if (
            $unknownError = $this->unknownFieldsError(
                $body,
                \GaragePro\Services\PeppolService::SETTINGS_FIELDS
            )
        ) {
            return $unknownError;
        }
        if (empty($body)) {
            return $this->error('Geen data ontvangen', 'VALIDATION_ERROR', [], 422);
        }

        $result = $this->peppol->updateSettings($body);

        if ($result) {
            return $this->success(['message' => 'Peppol instellingen opgeslagen']);
        }

        return $this->error('Geen geldige velden om bij te werken', 'VALIDATION_ERROR', [], 422);
    }

    /**
     * POST /api/v1/peppol/test
     * Test connection to Storecove API
     */
    public function testConnection(): Response
    {
        $this->requirePermission('peppol', 'testConnection');

        $result = $this->peppol->testConnection();

        if ($result['success']) {
            return $this->success($result);
        }

        return $this->error($result['error'] ?? 'Verbinding mislukt', 'CONNECTION_ERROR', [], 502);
    }

    /**
     * POST /api/v1/peppol/send/{id}
     * Send an invoice via Peppol
     */
    public function send(): Response
    {
        $this->requirePermission('peppol', 'send');

        $invoiceId = (int) $this->request->getParam('id');
        if (!$invoiceId) {
            return $this->error('Geen factuur ID opgegeven', 'VALIDATION_ERROR', [], 422);
        }

        $result = $this->peppol->sendInvoice($invoiceId);

        if ($result['success']) {
            return $this->success($result);
        }

        return $this->error($result['error'] ?? 'Verzending mislukt', 'PEPPOL_ERROR', [], 502);
    }

    /**
     * GET /api/v1/peppol/status/{id}
     * Check delivery status of a Peppol invoice
     */
    public function status(): Response
    {
        $this->requirePermission('peppol', 'status');

        $invoiceId = (int) $this->request->getParam('id');
        if (!$invoiceId) {
            return $this->error('Geen factuur ID opgegeven', 'VALIDATION_ERROR', [], 422);
        }

        $result = $this->peppol->checkStatus($invoiceId);

        if ($result['success']) {
            return $this->success($result);
        }

        return $this->error($result['error'] ?? 'Status ophalen mislukt', 'PEPPOL_ERROR', [], 502);
    }

    /**
     * GET /api/v1/peppol/log/{id}
     * Get Peppol transmission log for an invoice
     */
    public function log(): Response
    {
        $this->requirePermission('peppol', 'log');

        $invoiceId = (int) $this->request->getParam('id');
        if (!$invoiceId) {
            return $this->error('Geen factuur ID opgegeven', 'VALIDATION_ERROR', [], 422);
        }

        $log = $this->peppol->getLog($invoiceId);

        return $this->success($log);
    }
}
