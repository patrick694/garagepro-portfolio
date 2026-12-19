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

        // Per-request DB-check (zoals AuthMiddleware): gedeactiveerd
        // portaalaccount of inactieve klant verliest direct toegang,
        // niet pas bij token-expiry. customer_id komt uit de DB,
        // niet uit het token.
        $account = \GaragePro\Core\Database::fetchOne(
            'SELECT cpa.id, cpa.customer_id, cpa.email, cpa.token_version
               FROM customer_portal_accounts cpa
               JOIN customers c ON c.id = cpa.customer_id
              WHERE cpa.id = ? AND cpa.is_active = 1 AND c.is_active = 1
              LIMIT 1',
            [(int) ($payload['portal_account_id'] ?? 0)]
        );
        // token_version: reset/wachtwoordwijziging maakt bestaande
        // portaal-JWTs direct ongeldig.
        if (
            !$account
            || (int) ($payload['tv'] ?? -1) !== (int) $account['token_version']
        ) {
            $response = new Response();
            return $response->unauthorized('Ongeldige of verlopen sessie. Log opnieuw in.');
        }

        $request->setAuthContext([
            'portal'            => true,
            'portal_account_id' => (int) $account['id'],
            'customer_id'       => (int) $account['customer_id'],
            'email'             => $account['email'],
            'role'              => 'customer',
        ]);

        $this->logger->debug('Portal authentication successful', [
            'portal_account_id' => $payload['portal_account_id'] ?? null,
            'customer_id'       => $payload['customer_id'] ?? null,
        ]);

        return null;
    }
}
