<?php

declare(strict_types=1);

namespace GaragePro\Middleware;

use GaragePro\Core\Request;
use GaragePro\Core\Response;
use GaragePro\Core\Logger;
use GaragePro\Core\StaffAuthenticator;
use GaragePro\Exceptions\AuthenticationException;
use GaragePro\Exceptions\AuthorizationException;

/**
 * Authentication Middleware
 *
 * De eigenlijke controles (token, token_version-revocatie,
 * must-change) zitten in StaffAuthenticator, gedeeld met de
 * Controller-fallback voor publieke cron-prefixen (GP-053).
 */
class AuthMiddleware
{
    private StaffAuthenticator $authenticator;
    private Logger $logger;

    public function __construct()
    {
        $this->authenticator = new StaffAuthenticator();
        $this->logger = new Logger();
    }

    public function handle(Request $request): ?Response
    {
        // Public routes worden beheerd door Router::$publicRoutes
        // Deze middleware wordt alleen aangeroepen voor niet-publieke routes.
        try {
            $context = $this->authenticator->authenticate(
                $request->getAuthToken(),
                $request->getMethod(),
                $request->getPath()
            );
        } catch (AuthenticationException $e) {
            $response = new Response();
            return $response->unauthorized($e->getMessage());
        } catch (AuthorizationException $e) {
            $response = new Response();
            return $response->error($e->getMessage(), $e->errorCode(), [], 403);
        }

        $request->setAuthContext([
            'user_id' => $context['user_id'],
            'role' => $context['role'],
            'email' => $context['email'],
        ]);

        // Propagate identity into the per-request trace context
        \GaragePro\Core\RequestContext::setUser(
            $context['user_id'],
            $context['role']
        );

        $this->logger->debug('Authentication successful', [
            'user_id' => $context['user_id'],
        ]);

        return null;
    }
}
