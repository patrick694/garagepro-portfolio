<?php

declare(strict_types=1);

namespace GaragePro\Middleware;

use GaragePro\Core\Request;
use GaragePro\Core\Response;
use GaragePro\Core\Auth;
use GaragePro\Core\Logger;

/**
 * Authentication Middleware
 */
class AuthMiddleware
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
        // Public routes worden beheerd door Router::$publicRoutes
        // Deze middleware wordt alleen aangeroepen voor niet-publieke routes.

        $token = $request->getAuthToken();

        if (!$token) {
            $response = new Response();
            return $response->unauthorized('Niet ingelogd of sessie verlopen');
        }

        $payload = $this->auth->verifyToken($token);

        if (!$payload || !empty($payload['portal'])) {
            $response = new Response();
            return $response->unauthorized('Niet ingelogd of sessie verlopen');
        }

        // Per-request check: gedeactiveerde user / rolwijziging direct effectief
        $user = \GaragePro\Core\Database::fetchOne(
            'SELECT id, email, role, is_active, token_version, must_change_password
             FROM users WHERE id = ? LIMIT 1',
            [(int) ($payload['user_id'] ?? 0)]
        );
        // token_version: wachtwoord-/2FA-wijziging verhoogt de versie
        // in de DB; oudere access-JWTs (ook zonder 'tv'-claim) zijn
        // daarmee direct ongeldig i.p.v. tot expiry te overleven.
        if (
            !$user || !$user['is_active']
            || (int) ($payload['tv'] ?? -1) !== (int) $user['token_version']
        ) {
            $response = new Response();
            return $response->unauthorized('Niet ingelogd of sessie verlopen');
        }
        $payload['role'] = $user['role'];
        $payload['email'] = $user['email'];

        // must_change_password in echte productie: restricted sessie.
        // Alleen eigen profiel lezen + wachtwoord wijzigen; al de
        // rest 403 tot het wachtwoord gewijzigd is (ook voor tokens
        // van vóór de vlag). Dev/demo worden niet beperkt.
        if (
            \GaragePro\Config\BootGuard::passwordChangeRequired(
                \GaragePro\Config\Config::env(),
                !empty($user['must_change_password'])
            )
        ) {
            $allowed = ($request->getMethod() === 'GET'
                    && $request->getPath() === '/api/v1/auth/me')
                || ($request->getMethod() === 'POST'
                    && $request->getPath() === '/api/v1/auth/change-password');
            if (!$allowed) {
                $response = new Response();
                return $response->error(
                    'Wijzig eerst je wachtwoord',
                    'PASSWORD_CHANGE_REQUIRED',
                    [],
                    403
                );
            }
        }

        $request->setAuthContext([
            'user_id' => (int) $user['id'],
            'role' => $user['role'],
            'email' => $user['email'],
        ]);

        // Propagate identity into the per-request trace context
        \GaragePro\Core\RequestContext::setUser(
            (int) ($payload['user_id'] ?? 0),
            $payload['role'] ?? ''
        );

        $this->logger->debug('Authentication successful', [
            'user_id' => $payload['user_id'] ?? null,
        ]);

        return null;
    }
}
