<?php

declare(strict_types=1);

namespace GaragePro\Middleware;

use GaragePro\Core\Request;
use GaragePro\Core\Response;
use GaragePro\Core\Auth;
use GaragePro\Core\Logger;

/**
 * CustomerPortalMiddleware — JWT-authenticatie voor klantenportaal.
 */
class CustomerPortalMiddleware
{
    private Auth $auth;
    private Logger $logger;

    public function __construct()
    {
        $this->auth = new Auth();
        $this->logger = new Logger();
    }

    public function handle(Request $request): ?Response
    {
        $token = $request->getAuthToken();

        if (!$token) {
            $response = new Response();
            return $response->unauthorized('Niet ingelogd. Log in op het klantenportaal.');
        }

        $payload = $this->auth->verifyToken($token);

        if (!$payload) {
            $response = new Response();
            return $response->unauthorized('Ongeldige of verlopen sessie. Log opnieuw in.');
        }

        if (($payload['portal'] ?? false) !== true) {
            $response = new Response();
            return $response->unauthorized('Geen toegang. Dit is geen klantenportaal account.');
        }

        $request->setAuthContext([
            'portal'            => true,
            'portal_account_id' => (int) ($payload['portal_account_id'] ?? 0),
            'customer_id'       => (int) ($payload['customer_id'] ?? 0),
            'email'             => $payload['email'] ?? '',
            'role'              => 'customer',
        ]);

        $this->logger->debug('Portal authentication successful', [
            'portal_account_id' => $payload['portal_account_id'] ?? null,
            'customer_id'       => $payload['customer_id'] ?? null,
        ]);

        return null;
    }
}
