<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Auth;
use GaragePro\Core\Controller;
use GaragePro\Core\Database;
use GaragePro\Core\Response;
use GaragePro\Services\TwoFactorService;
use GaragePro\Utils\RateLimiter;
use GaragePro\Utils\SecurityHelper;

/**
 * TwoFactorController — TOTP-2FA (v41).
 *
 *   POST /api/v1/auth/2fa/setup    (auth+re-auth) {password} → {secret, otpauth_url}
 *   POST /api/v1/auth/2fa/enable   (auth+re-auth) {password, code}
 *          → {enabled, recovery_codes[], token, refresh_token} (verse
 *          tokens: oude JWTs/refresh zijn door de 2FA-wijziging dood)
 *   POST /api/v1/auth/2fa/disable  (auth)  {password, code} → {enabled:false}
 *   GET  /api/v1/auth/2fa/status   (auth)  {enabled, recovery_codes_remaining}
 *   POST /api/v1/auth/2fa/verify   (publiek, challenge) {challenge_token, code}
 *          → normale login-response (token + refresh_token + user)
 *   POST /api/v1/users/{id}/2fa/reset (admin, audit-log)
 */
class TwoFactorController extends Controller
{
    private function service(): TwoFactorService
    {
        return new TwoFactorService(Database::getInstance());
    }

    public function status(): Response
    {
        $auth = $this->requireAuth();
        $status = $this->service()->status((int) $auth['user_id']);
        return $this->success([
            'enabled' => $status['enabled'],
            'recovery_codes_remaining' => $status['recovery_codes_remaining'],
        ]);
    }

    public function setup(): Response
    {
        $auth = $this->requireAuth();
        [$allowed, , $retryAfter] = RateLimiter::check(
            '2fa-setup:' . (int) $auth['user_id'],
            10,
            300,
            failClosed: true
        );
        if (!$allowed) {
            return $this->rateLimited($retryAfter);
        }
        $data = $this->getRequest()->getJson();
        if ($unknownError = $this->unknownFieldsError($data, ['password'])) {
            return $unknownError;
        }
        if (!$this->verifyCurrentPassword((int) $auth['user_id'], $data['password'] ?? null)) {
            return $this->error(
                'Huidig wachtwoord is verplicht en moet kloppen',
                'REAUTH_REQUIRED',
                [],
                401
            );
        }
        $user = Database::fetchOne(
            'SELECT email FROM users WHERE id = ? LIMIT 1',
            [(int) $auth['user_id']]
        );
        $result = $this->service()->setup(
            (int) $auth['user_id'],
            (string) ($user['email'] ?? $auth['email'] ?? '')
        );
        if ($result['status'] === 'already_enabled') {
            return $this->error(
                'Tweestapsverificatie is al actief; schakel ze eerst uit om opnieuw in te stellen',
                'TWO_FACTOR_ALREADY_ENABLED',
                [],
                409
            );
        }
        return $this->success([
            'secret' => $result['secret'],
            'otpauth_url' => $result['otpauth_url'],
        ]);
    }

    public function enable(): Response
    {
        $auth = $this->requireAuth();
        $userId = (int) $auth['user_id'];
        [$allowed, , $retryAfter] = RateLimiter::check("2fa-enable:{$userId}", 10, 300, failClosed: true);
        if (!$allowed) {
            return $this->rateLimited($retryAfter);
        }
        $data = $this->getRequest()->getJson();
        if ($unknownError = $this->unknownFieldsError($data, ['code', 'password'])) {
            return $unknownError;
        }
        $code = is_string($data['code'] ?? null) ? trim($data['code']) : '';
        if ($code === '') {
            return $this->error('Verificatiecode is verplicht', 'VALIDATION_ERROR', [], 422);
        }
        if (!$this->verifyCurrentPassword($userId, $data['password'] ?? null)) {
            return $this->error(
                'Huidig wachtwoord is verplicht en moet kloppen',
                'REAUTH_REQUIRED',
                [],
                401
            );
        }
        $result = $this->service()->enable($userId, $code, SecurityHelper::getClientIp());
        return match ($result['status']) {
            'ok' => $this->success(array_merge([
                'enabled' => true,
                'recovery_codes' => $result['recovery_codes'],
            ], $this->freshTokens($userId))),
            'already_enabled' => $this->error(
                'Tweestapsverificatie is al actief',
                'TWO_FACTOR_ALREADY_ENABLED',
                [],
                409
            ),
            'no_pending' => $this->error(
                'Start eerst de 2FA-instelling (setup) voor je activeert',
                'VALIDATION_ERROR',
                [],
                422
            ),
            default => $this->error('Ongeldige verificatiecode', 'TWO_FACTOR_INVALID_CODE', [], 422),
        };
    }

    public function disable(): Response
    {
        $auth = $this->requireAuth();
        $userId = (int) $auth['user_id'];
        [$allowed, , $retryAfter] = RateLimiter::check("2fa-disable:{$userId}", 5, 300, failClosed: true);
        if (!$allowed) {
            return $this->rateLimited($retryAfter);
        }
        $data = $this->getRequest()->getJson();
        if ($unknownError = $this->unknownFieldsError($data, ['password', 'code'])) {
            return $unknownError;
        }
        $password = is_string($data['password'] ?? null) ? $data['password'] : '';
        $code = is_string($data['code'] ?? null) ? trim($data['code']) : '';
        if ($password === '' || $code === '') {
            return $this->error(
                'Wachtwoord en verificatiecode zijn verplicht',
                'VALIDATION_ERROR',
                [],
                422
            );
        }
        $user = Database::fetchOne(
            'SELECT password_hash FROM users WHERE id = ? LIMIT 1',
            [$userId]
        );
        if (!$user || !(new Auth())->verifyPassword($password, (string) $user['password_hash'])) {
            return $this->error('Ongeldig wachtwoord', 'AUTH_ERROR', [], 401);
        }
        $result = $this->service()->disable($userId, $code, SecurityHelper::getClientIp());
        return match ($result['status']) {
            'ok' => $this->success(
                array_merge(['enabled' => false], $this->freshTokens($userId))
            ),
            'not_enabled' => $this->error(
                'Tweestapsverificatie is niet actief',
                'VALIDATION_ERROR',
                [],
                422
            ),
            default => $this->error('Ongeldige verificatiecode', 'TWO_FACTOR_INVALID_CODE', [], 422),
        };
    }

    /**
     * POST /api/v1/auth/2fa/verify — tweede stap van de login.
     * Code mag een TOTP-code of een recovery code zijn.
     */
    public function verify(): Response
    {
        $ip = SecurityHelper::getClientIp();
        [$allowed, , $retryAfter] = RateLimiter::check("2fa-verify:{$ip}", 10, 300, failClosed: true);
        if (!$allowed) {
            return $this->rateLimited($retryAfter);
        }
        $data = $this->getRequest()->getJson();
        if ($unknownError = $this->unknownFieldsError($data, ['challenge_token', 'code'])) {
            return $unknownError;
        }
        $challengeToken = is_string($data['challenge_token'] ?? null)
            ? trim($data['challenge_token']) : '';
        $code = is_string($data['code'] ?? null) ? trim($data['code']) : '';
        if ($challengeToken === '' || $code === '') {
            return $this->error(
                'Challenge-token en verificatiecode zijn verplicht',
                'VALIDATION_ERROR',
                [],
                422
            );
        }
        $result = $this->service()->verifyChallenge($challengeToken, $code);
        if ($result['status'] === 'too_many_attempts') {
            return $this->error(
                'Te veel foute codes. Log opnieuw in om een nieuwe code te proberen.',
                'RATE_LIMITED',
                [],
                429
            );
        }
        if ($result['status'] !== 'ok' || !isset($result['user_id'])) {
            $message = $result['status'] === 'expired'
                ? 'De inlogpoging is verlopen. Log opnieuw in.'
                : 'Ongeldige verificatiecode';
            return $this->error($message, 'TWO_FACTOR_INVALID_CODE', [], 401);
        }
        $user = Database::fetchOne(
            'SELECT id, email, name, role, is_active, token_version FROM users WHERE id = ? LIMIT 1',
            [$result['user_id']]
        );
        if (!$user || !$user['is_active']) {
            return $this->error('Ongeldige inloggegevens', 'AUTH_ERROR', [], 401);
        }
        RateLimiter::reset("2fa-verify:{$ip}");
        return (new AuthController($this->request))->issueLoginResponse($user, $ip);
    }

    /** POST /api/v1/users/{id}/2fa/reset — alleen admin, met audit-log. */
    public function adminReset(): Response
    {
        $auth = $this->requireRole('admin');
        $data = $this->getRequest()->getJson();
        if ($unknownError = $this->unknownFieldsError($data, [])) {
            return $unknownError;
        }
        $targetId = (int) $this->getRequest()->getParam('id');
        if ($targetId === (int) $auth['user_id']) {
            return $this->error(
                'Je eigen 2FA schakel je uit via wachtwoord + code, niet via admin-reset',
                'VALIDATION_ERROR',
                [],
                422
            );
        }
        $target = Database::fetchOne('SELECT id FROM users WHERE id = ? LIMIT 1', [$targetId]);
        if (!$target) {
            return $this->notFound('Gebruiker niet gevonden');
        }
        $this->service()->adminReset(
            (int) $auth['user_id'],
            $targetId,
            SecurityHelper::getClientIp()
        );
        $this->getLogger()->warning('2FA gereset door admin', [
            'actor_user_id' => (int) $auth['user_id'],
            'target_user_id' => $targetId,
        ]);
        return $this->success(['enabled' => false, 'user_id' => $targetId]);
    }

    /** Re-auth: huidig wachtwoord verplicht voor 2FA-wijzigingen. */
    private function verifyCurrentPassword(int $userId, mixed $password): bool
    {
        if (!is_string($password) || $password === '') {
            return false;
        }
        $user = Database::fetchOne(
            'SELECT password_hash FROM users WHERE id = ? LIMIT 1',
            [$userId]
        );
        return $user !== null
            && (new Auth())->verifyPassword($password, (string) $user['password_hash']);
    }

    /**
     * Verse tokens na een 2FA-wijziging (token_version is verhoogd,
     * oude access/refresh zijn ingetrokken).
     *
     * @return array<string, mixed>
     */
    private function freshTokens(int $userId): array
    {
        $user = Database::fetchOne(
            'SELECT id, email, name, role, token_version FROM users WHERE id = ? LIMIT 1',
            [$userId]
        );
        if ($user === null) {
            return [];
        }
        $token = (new Auth())->generateToken([
            'user_id' => (int) $user['id'],
            'email' => $user['email'],
            'role' => $user['role'],
            'tv' => (int) $user['token_version'],
        ]);
        $refresh = (new \GaragePro\Services\RefreshTokenService(Database::getInstance()))
            ->issue($userId, $_SERVER['HTTP_USER_AGENT'] ?? null, SecurityHelper::getClientIp());
        return ['token' => $token, 'refresh_token' => $refresh['token']];
    }

    private function rateLimited(int $retryAfter): Response
    {
        return $this->error(
            'Te veel pogingen. Probeer later opnieuw.',
            'RATE_LIMITED',
            ['retry_after' => $retryAfter],
            429
        )->setHeader('Retry-After', (string) $retryAfter);
    }
}
