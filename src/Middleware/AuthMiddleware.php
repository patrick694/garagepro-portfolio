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
            'SELECT id, email, role, is_active FROM users WHERE id = ? LIMIT 1',
            [(int) ($payload['user_id'] ?? 0)]
        );
        if (!$user || !$user['is_active']) {
            $response = new Response();
            return $response->unauthorized('Niet ingelogd of sessie verlopen');
        }
        $payload['role'] = $user['role'];
        $payload['email'] = $user['email'];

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
