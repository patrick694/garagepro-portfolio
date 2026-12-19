<?php

declare(strict_types=1);

namespace GaragePro\Core;

use GaragePro\Config\BootGuard;
use GaragePro\Config\Config;
use GaragePro\Exceptions\AuthenticationException;
use GaragePro\Exceptions\AuthorizationException;

/**
 * Eén gedeelde staff-authenticatie voor AuthMiddleware én de
 * Controller::requireAuth()-fallback (GP-053). De fallback sloeg
 * token_version- en must-change-controles over, waardoor een
 * ingetrokken of restricted token op de publieke cron-prefixen
 * (automation/jobs/notifications) als admin bleef werken.
 *
 * Gooit AuthenticationException (401: geen/ongeldig/ingetrokken
 * token, gedeactiveerde user) of AuthorizationException met code
 * PASSWORD_CHANGE_REQUIRED (403: must-change in echte productie,
 * behalve eigen profiel lezen + wachtwoord wijzigen).
 */
class StaffAuthenticator
{
    private Auth $auth;

    public function __construct(?Auth $auth = null)
    {
        $this->auth = $auth ?? new Auth();
    }

    /**
     * @return array{user_id: int, role: string, email: string, name: mixed}
     */
    public function authenticate(?string $token, string $method = '', string $path = ''): array
    {
        if (!$token) {
            throw new AuthenticationException('Niet ingelogd of sessie verlopen');
        }
        $payload = $this->auth->verifyToken($token);
        if (!$payload || !empty($payload['portal'])) {
            throw new AuthenticationException('Niet ingelogd of sessie verlopen');
        }

        // Per-request check: gedeactiveerde user / rolwijziging /
        // token-revocatie direct effectief, op élke route.
        $user = Database::fetchOne(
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
            throw new AuthenticationException('Niet ingelogd of sessie verlopen');
        }

        // must_change_password in echte productie: restricted sessie.
        // Alleen eigen profiel lezen + wachtwoord wijzigen; al de
        // rest 403 tot het wachtwoord gewijzigd is (ook voor tokens
        // van vóór de vlag). Dev/demo worden niet beperkt.
        if (
            BootGuard::passwordChangeRequired(
                Config::env(),
                !empty($user['must_change_password'])
            )
        ) {
            $allowed = ($method === 'GET' && $path === '/api/v1/auth/me')
                || ($method === 'POST' && $path === '/api/v1/auth/change-password');
            if (!$allowed) {
                throw new AuthorizationException(
                    'Wijzig eerst je wachtwoord',
                    'PASSWORD_CHANGE_REQUIRED'
                );
            }
        }

        return [
            'user_id' => (int) $user['id'],
            'role' => (string) $user['role'],
            'email' => (string) $user['email'],
            'name' => $payload['name'] ?? null,
        ];
    }
}
