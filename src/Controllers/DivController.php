<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\Response;
use GaragePro\Services\DivService;

/**
 * DivController — handles DIV (Dienst Inschrijving Voertuigen) endpoints
 *
 * Belgische wetgeving:
 * - KB 20/07/2001: inschrijving van voertuigen
 * - Garage moet geregistreerd zijn bij DIV met KBO-nummer
 * - WebDIV portaal: https://webdiv.mobilit.fgov.be
 *
 * Endpoints:
 *   GET    /api/v1/div/settings    - Get DIV configuration
 *   PUT    /api/v1/div/settings    - Update DIV configuration
 *   POST   /api/v1/div/test        - Test configuration completeness
 */
class DivController extends Controller
{
    private DivService $div;

    public function __construct(?\GaragePro\Core\Request $request = null)
    {
        parent::__construct($request);
        $this->div = new DivService();
    }

    /**
     * GET /api/v1/div/settings
     */
    public function getSettings(): Response
    {
        $this->requirePermission('div', 'getSettings');

        $settings = $this->div->getSettings();

        if ($settings['has_password']) {
            $settings['password_masked'] = '••••••••';
        } else {
            $settings['password_masked'] = '';
        }

        return $this->success($settings);
    }

    /**
     * PUT /api/v1/div/settings
     */
    public function updateSettings(): Response
    {
        $this->requirePermission('div', 'updateSettings');

        $body = $this->request->getJson();
        if ($unknownError = $this->unknownFieldsError($body, \GaragePro\Services\DivService::SETTINGS_FIELDS)) {
            return $unknownError;
        }
        if (empty($body)) {
            return $this->error('Geen data ontvangen', 'VALIDATION_ERROR', [], 422);
        }

        try {
            $result = $this->div->updateSettings($body);

            if ($result) {
                return $this->success(['message' => 'DIV instellingen opgeslagen']);
            }

            return $this->error('Geen geldige velden om bij te werken', 'VALIDATION_ERROR', [], 422);
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 'VALIDATION_ERROR', [], 422);
        }
    }

    /**
     * POST /api/v1/div/test
     */
    public function testConnection(): Response
    {
        $this->requirePermission('div', 'testConnection');

        $result = $this->div->testConnection();

        if ($result['success']) {
            return $this->success($result);
        }

        return $this->error($result['message'], 'CONFIG_INCOMPLETE', $result, 422);
    }
}
