<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\Response;
use GaragePro\Services\PeppolService;
use GaragePro\Utils\RateLimiter;
use GaragePro\Utils\SecurityHelper;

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
 *   POST   /api/v1/peppol/validate/{id}  - EN16931-validatie (NL-fouten)
 *   GET    /api/v1/peppol/ubl/{id}       - UBL BIS 3.0 XML (?format=xml)
 *   POST   /api/v1/peppol/queue/{id}     - Verzending klaarzetten (queued)
 *   POST   /api/v1/peppol/retry/{id}     - Mislukte verzending opnieuw
 *   GET    /api/v1/peppol/lookup?vat=BE..- Peppol-first check btw-nummer
 *   POST   /api/v1/peppol/incoming       - Inkomende UBL importeren (XML/JSON)
 *   GET    /api/v1/peppol/incoming       - Inkomende facturen lijst
 *   GET    /api/v1/peppol/incoming/{id}  - Inkomende factuur + UBL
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

        $outcome = $this->peppol->sendInvoice($invoiceId);

        if ($outcome['success']) {
            return $this->success($outcome);
        }
        if (($outcome['code'] ?? '') === 'VALIDATION_ERROR') {
            return $this->error(
                (string) ($outcome['error'] ?? 'Peppol-validatie mislukt'),
                'VALIDATION_ERROR',
                ['errors' => $outcome['errors'] ?? []],
                422
            );
        }
        if (($outcome['code'] ?? '') === 'ALREADY_SENT') {
            return $this->error((string) ($outcome['error'] ?? 'Al verstuurd'), 'ALREADY_SENT', [], 409);
        }

        return $this->error($outcome['error'] ?? 'Verzending mislukt', 'PEPPOL_ERROR', [], 502);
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

        $outcome = $this->peppol->checkStatus($invoiceId);

        if ($outcome['success']) {
            return $this->success($outcome);
        }
        if (($outcome['code'] ?? '') === 'NOT_FOUND') {
            return $this->notFound('Factuur niet gevonden');
        }

        return $this->error($outcome['error'] ?? 'Status ophalen mislukt', 'PEPPOL_ERROR', [], 502);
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

    /** POST /api/v1/peppol/validate/{id} — EN16931-validatie zonder verzending. */
    public function validate(): Response
    {
        $this->requirePermission('peppol', 'validate');
        $invoiceId = (int) $this->request->getParam('id');
        if (!$invoiceId) {
            return $this->error('Geen factuur ID opgegeven', 'VALIDATION_ERROR', [], 422);
        }
        $outcome = $this->peppol->validateInvoice($invoiceId);
        if (!$outcome['success']) {
            return $this->notFound('Factuur niet gevonden');
        }
        return $this->success($outcome);
    }

    /** GET /api/v1/peppol/ubl/{id} — UBL XML als JSON, of rauw met ?format=xml. */
    public function ubl(): Response
    {
        $this->requirePermission('peppol', 'ubl');
        $invoiceId = (int) $this->request->getParam('id');
        if (!$invoiceId) {
            return $this->error('Geen factuur ID opgegeven', 'VALIDATION_ERROR', [], 422);
        }
        $outcome = $this->peppol->generateUbl($invoiceId);
        if (!$outcome['success']) {
            return $this->error(
                'UBL kan niet gegenereerd worden: ' . implode('; ', $outcome['errors'] ?? []),
                'VALIDATION_ERROR',
                ['errors' => $outcome['errors'] ?? []],
                422
            );
        }
        if ($this->request->getQuery('format') === 'xml') {
            $response = new Response($outcome['xml'] ?? '');
            $response->setHeader('Content-Type', 'application/xml; charset=UTF-8');
            $response->setHeader(
                'Content-Disposition',
                'attachment; filename="' . ($outcome['filename'] ?? 'peppol.xml') . '"'
            );
            return $response;
        }
        return $this->success(['xml' => $outcome['xml'] ?? '', 'filename' => $outcome['filename'] ?? null]);
    }

    /** POST /api/v1/peppol/queue/{id} — status queued + job. */
    public function queue(): Response
    {
        return $this->queueOrRetry(false);
    }

    /** POST /api/v1/peppol/retry/{id} — alleen na failed. */
    public function retry(): Response
    {
        return $this->queueOrRetry(true);
    }

    private function queueOrRetry(bool $isRetry): Response
    {
        $this->requirePermission('peppol', $isRetry ? 'retry' : 'queue');
        $invoiceId = (int) $this->request->getParam('id');
        if (!$invoiceId) {
            return $this->error('Geen factuur ID opgegeven', 'VALIDATION_ERROR', [], 422);
        }
        $outcome = $this->peppol->queueInvoice($invoiceId, $isRetry);
        if ($outcome['success']) {
            return $this->success($outcome, 202);
        }
        return match ($outcome['code'] ?? '') {
            'NOT_FOUND' => $this->notFound('Factuur niet gevonden'),
            'ALREADY_SENT' => $this->error((string) ($outcome['error'] ?? 'Al verstuurd'), 'ALREADY_SENT', [], 409),
            default => $this->error(
                (string) ($outcome['error'] ?? 'Klaarzetten mislukt'),
                'VALIDATION_ERROR',
                ['errors' => $outcome['errors'] ?? []],
                422
            ),
        };
    }

    /** GET /api/v1/invoices/{id}/peppol-lookup — SMP-check voor factuurklant. */
    public function invoiceLookup(): Response
    {
        $this->requirePermission('peppol', 'lookup');
        $invoiceId = (int) $this->request->getParam('id');
        if (!$invoiceId) {
            return $this->error('Geen factuur ID opgegeven', 'VALIDATION_ERROR', [], 422);
        }
        $result = $this->peppol->lookupForInvoice($invoiceId);
        if ($result === null) {
            return $this->notFound('Factuur niet gevonden');
        }
        return $this->success($result);
    }

    /** GET /api/v1/peppol/lookup?vat=BE0123456749 — Peppol-first check (SML/SMP). */
    public function lookup(): Response
    {
        $this->requirePermission('peppol', 'lookup');
        [$allowed, , $retryAfter] = RateLimiter::check(
            'peppol-lookup:' . SecurityHelper::getClientIp(),
            30,
            300,
            true
        );
        if (!$allowed) {
            return $this->error('Te veel Peppol-lookups', 'RATE_LIMITED', ['retry_after' => $retryAfter], 429)
                ->setHeader('Retry-After', (string) $retryAfter);
        }
        $vat = (string) ($this->request->getQuery('vat') ?? '');
        if (trim($vat) === '') {
            return $this->error('Queryparameter vat is verplicht', 'VALIDATION_ERROR', [], 422);
        }
        return $this->success($this->peppol->lookupParticipant($vat));
    }

    /**
     * POST /api/v1/peppol/incoming — inkomende leveranciers-UBL.
     * Body: ruwe XML (Content-Type application/xml) of JSON {"xml": "..."}.
     * Idempotent op leverancier + factuurnummer (duplicate=true).
     */
    public function importIncoming(): Response
    {
        $this->requirePermission('peppol', 'importIncoming');
        $body = (string) ($this->request->getBody() ?? '');
        $xml = $body;
        if (str_contains((string) ($this->request->getHeader('Content-Type') ?? ''), 'application/json')) {
            $json = $this->request->getJson();
            if ($unknownError = $this->unknownFieldsError($json, ['xml'])) {
                return $unknownError;
            }
            $xml = (string) ($json['xml'] ?? '');
        }
        if (trim($xml) === '') {
            return $this->error('Geen UBL XML ontvangen', 'VALIDATION_ERROR', [], 422);
        }
        $outcome = $this->peppol->importIncomingUbl($xml);
        if (!$outcome['success']) {
            return $this->error(
                (string) ($outcome['error'] ?? 'Import mislukt'),
                'VALIDATION_ERROR',
                ['errors' => $outcome['errors'] ?? []],
                422
            );
        }
        return $this->success($outcome, ($outcome['duplicate'] ?? false) ? 200 : 201);
    }

    /** GET /api/v1/peppol/incoming — lijst inkomende facturen. */
    public function listIncoming(): Response
    {
        $this->requirePermission('peppol', 'listIncoming');
        $items = $this->peppol->listIncoming();
        return $this->success(['items' => $items, 'total' => count($items)]);
    }

    /** GET /api/v1/peppol/incoming/{id} — detail incl. originele UBL. */
    public function showIncoming(): Response
    {
        $this->requirePermission('peppol', 'showIncoming');
        $id = (int) $this->request->getParam('id');
        $item = $id ? $this->peppol->getIncoming($id) : null;
        if ($item === null) {
            return $this->notFound('Inkomende factuur niet gevonden');
        }
        return $this->success($item);
    }
}
