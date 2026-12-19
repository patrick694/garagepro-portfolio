<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\Response;
use GaragePro\Core\Auth;
use GaragePro\Core\Database;
use GaragePro\Core\Request;
use GaragePro\Services\RefreshTokenService;
use GaragePro\Services\TwoFactorService;

/**
 * Auth Controller - Echte database authenticatie
 */
class AuthController extends Controller
{
    private Auth $auth;

    public function __construct(?Request $request = null)
    {
        parent::__construct($request);
        $this->auth = new Auth();
    }

    /**
     * Login met email en wachtwoord tegen de database
     */
    public function login(): Response
    {
        try {
            $ip = \GaragePro\Utils\SecurityHelper::getClientIp();
            $data = $this->getRequest()->getJson();
            if ($unknownError = $this->unknownFieldsError($data, ['email', 'password'])) {
                return $unknownError;
            }
            // Type-controle: een array/bool als email of wachtwoord gaf
            // een PDO-/TypeError (500/422 zonder uitleg) i.p.v. validatie.
            if (!is_string($data['email'] ?? null) || !is_string($data['password'] ?? null)) {
                return $this->error('Email en wachtwoord zijn verplicht', 'VALIDATION_ERROR', [], 422);
            }
            $email = trim($data['email']);
            $password = $data['password'];

            if ($email === '' || $password === '') {
                return $this->error('Email en wachtwoord zijn verplicht', 'VALIDATION_ERROR', [], 422);
            }

            // Rate limiting vóór de user-lookup (geen DB-werk of
            // timing-signaal voor geblokkeerde pogingen): paar-
            // (IP+e-mail), IP- en e-mailteller, zie LoginThrottle
            // (GP-065 lockout-DoS/spraying).
            $ip = \GaragePro\Utils\SecurityHelper::getClientIp();
            $keys = \GaragePro\Utils\LoginThrottle::keys('login', $ip, $email);
            $window = \GaragePro\Utils\LoginThrottle::WINDOW_SECONDS;
            [$pairOk, $pairRemaining, $pairRetry] = \GaragePro\Utils\RateLimiter::check(
                $keys['pair'],
                \GaragePro\Utils\LoginThrottle::PAIR_MAX,
                $window,
                failClosed: true
            );
            [$ipOk, , $ipRetry] = \GaragePro\Utils\RateLimiter::check(
                $keys['ip'],
                \GaragePro\Utils\LoginThrottle::IP_MAX,
                $window,
                failClosed: true
            );
            [$emailOk, $emailRemaining, $emailRetry] = \GaragePro\Utils\RateLimiter::check(
                $keys['email'],
                \GaragePro\Utils\LoginThrottle::EMAIL_MAX,
                $window,
                failClosed: true
            );
            if (!$pairOk || !$ipOk || !$emailOk) {
                $retryAfter = max($pairRetry, $ipRetry, $emailRetry);
                $this->getLogger()->warning('Rate limit bereikt voor login', ['ip' => $ip]);
                return $this->error(
                    'Te veel inlogpogingen. Probeer over ' . ceil($retryAfter / 60) . ' minuten opnieuw.',
                    'RATE_LIMITED',
                    ['retry_after' => $retryAfter],
                    429
                )->setHeader('Retry-After', (string) $retryAfter);
            }
            // Progressieve vertraging bij herhaalde pogingen.
            \GaragePro\Utils\LoginThrottle::sleep(
                \GaragePro\Utils\LoginThrottle::delaySeconds(
                    \GaragePro\Utils\LoginThrottle::attempts(
                        \GaragePro\Utils\LoginThrottle::PAIR_MAX,
                        $pairRemaining
                    ),
                    \GaragePro\Utils\LoginThrottle::attempts(
                        \GaragePro\Utils\LoginThrottle::EMAIL_MAX,
                        $emailRemaining
                    )
                )
            );

            // Zoek gebruiker in database
            $db = Database::getInstance();
            $stmt = $db->prepare('SELECT id, email, password_hash, name, role, is_active, token_version, must_change_password FROM users WHERE email = :email LIMIT 1');
            $stmt->execute([':email' => $email]);
            $user = $stmt->fetch(\PDO::FETCH_ASSOC);
            // Dummy-hash verify bij onbekend/inactief: uniforme fout + timing
            $hash = $user['password_hash'] ?? '$2y$12$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';
            $passwordOk = $this->auth->verifyPassword($password, $hash);
            if (!$user || !$user['is_active'] || !$passwordOk) {
                $this->getLogger()->warning('Ongeldig wachtwoord', ['email' => $email]);
                return $this->error('Ongeldige inloggegevens', 'AUTH_ERROR', [], 401);
            }

            // Echte productie (geen DEMO_MODE): de publiek bekende
            // demo-login is fail-closed geblokkeerd, ook als de
            // seed-admin nog niet gewijzigd is. Dev/demo: ongewijzigd.
            if (
                \GaragePro\Config\BootGuard::demoCredentialBlocked(
                    \GaragePro\Config\Config::env(),
                    $password
                )
            ) {
                $this->getLogger()->warning(
                    'Demo-login geblokkeerd in productie',
                    ['email' => $email]
                );
                return $this->error(
                    'Demo-inloggegevens zijn uitgeschakeld in productie. '
                    . 'Stel eerst een eigen adminwachtwoord in via de server.',
                    'DEMO_CREDENTIALS_BLOCKED',
                    [],
                    403
                );
            }

            // Wachtwoord klopt: alleen de paar-teller (dit IP +
            // dit account) resetten. IP- en e-mailteller bewust
            // niet volledig resetten (GP-065): anders reset een
            // geslaagde login de spraying-teller en kan een
            // aanvaller met één geldig account onbeperkt blijven
            // proberen tegen andere accounts.
            \GaragePro\Utils\RateLimiter::reset($keys['pair']);

            // 2FA actief? Dan nog géén tokens: eerst een kortlevende
            // challenge die via /auth/2fa/verify met TOTP- of
            // recovery-code wordt ingewisseld.
            $twoFactor = new TwoFactorService($db);
            if ($twoFactor->isEnabled((int) $user['id'])) {
                $challenge = $twoFactor->createChallenge((int) $user['id']);
                return $this->success([
                    'two_factor_required' => true,
                    'challenge_token' => $challenge,
                    'expires_in' => TwoFactorService::CHALLENGE_TTL_SECONDS,
                ], 200);
            }

            return $this->issueLoginResponse($user, $ip);
        } catch (\Exception $e) {
            $this->getLogger()->error('Login fout', ['error' => $e->getMessage()]);
            return $this->error('Authenticatie mislukt', 'AUTH_ERROR', [], 500);
        }
    }

    /**
     * Geef volledige login-tokens uit (na wachtwoord, en indien
     * actief na 2FA-verificatie). Gedeeld met TwoFactorController.
     *
     * @param array<string, mixed> $user users-rij (id, email, name, role)
     */
    public function issueLoginResponse(array $user, string $ip): Response
    {
        $db = Database::getInstance();
        $db->prepare('UPDATE users SET last_login = NOW() WHERE id = :id')
            ->execute([':id' => $user['id']]);
        $mustChange = !empty($user['must_change_password']);
        $restricted = \GaragePro\Config\BootGuard::passwordChangeRequired(
            \GaragePro\Config\Config::env(),
            $mustChange
        );
        // Restricted (alleen echte productie + must_change): kort
        // token, géén refresh-token; AuthMiddleware laat daarmee
        // alleen /auth/me en /auth/change-password toe.
        $token = $this->auth->generateToken([
            'user_id' => (int) $user['id'],
            'email' => $user['email'],
            'role' => $user['role'],
            'tv' => (int) ($user['token_version'] ?? 0),
            'pwd_change' => $restricted,
        ], $restricted ? 900 : null);
        $refresh = $restricted ? null : (new RefreshTokenService($db))->issue(
            (int) $user['id'],
            $_SERVER['HTTP_USER_AGENT'] ?? null,
            $ip
        );
        $this->getLogger()->info('Gebruiker ingelogd', ['user_id' => $user['id'], 'email' => $user['email']]);
        return $this->success([
            'token' => $token,
            'refresh_token' => $refresh['token'] ?? null,
            'expires_in' => $restricted
                ? 900
                : (int) \GaragePro\Config\Config::getInstance()->get('jwt.expiration', 3600),
            'refresh_expires_in' => $restricted ? 0 : RefreshTokenService::TTL_SECONDS,
            'must_change_password' => $mustChange,
            'password_change_required' => $restricted,
            'user' => [
                'user_id' => (int) $user['id'],
                'email' => $user['email'],
                'name' => $user['name'],
                'role' => $user['role'],
                'must_change_password' => $mustChange,
            ],
        ], 200);
    }

    /**
     * POST /api/v1/auth/change-password — eigen wachtwoord wijzigen
     * (huidig wachtwoord vereist). Enige mutatie die een restricted
     * must-change-token in productie mag doen; daarna opnieuw inloggen.
     */
    public function changePassword(): Response
    {
        try {
            $auth = $this->requireAuth();
            $userId = (int) ($auth['user_id'] ?? 0);
            $data = $this->getRequest()->getJson();
            if (
                $unknownError = $this->unknownFieldsError(
                    $data,
                    ['current_password', 'new_password']
                )
            ) {
                return $unknownError;
            }
            $current = $data['current_password'] ?? null;
            $new = $data['new_password'] ?? null;
            if (!is_string($current) || !is_string($new) || $current === '' || $new === '') {
                return $this->error(
                    'Huidig en nieuw wachtwoord zijn verplicht',
                    'VALIDATION_ERROR',
                    [],
                    422
                );
            }
            $ip = \GaragePro\Utils\SecurityHelper::getClientIp();
            [$allowed, , $retryAfter] = \GaragePro\Utils\RateLimiter::check(
                "change-password:{$userId}:{$ip}",
                5,
                300,
                failClosed: true
            );
            if (!$allowed) {
                return $this->rateLimited($retryAfter);
            }
            $user = Database::fetchOne(
                'SELECT id, password_hash, is_active FROM users WHERE id = ? LIMIT 1',
                [$userId]
            );
            if (!$user || !$user['is_active']) {
                return $this->error('Ongeldige inloggegevens', 'AUTH_ERROR', [], 401);
            }
            if (!$this->auth->verifyPassword($current, (string) $user['password_hash'])) {
                return $this->reauthRequired();
            }
            $errors = \GaragePro\Utils\PasswordPolicy::errors($new);
            if ($new === $current) {
                $errors[] = 'Nieuw wachtwoord moet verschillen van het huidige';
            }
            if (!empty($errors)) {
                return $this->validationError($errors);
            }
            $db = Database::getInstance();
            $db->prepare(
                'UPDATE users SET password_hash = :hash, must_change_password = 0,
                    password_changed_at = NOW(), token_version = token_version + 1
                 WHERE id = :id'
            )->execute([':hash' => $this->auth->hashPassword($new), ':id' => $userId]);
            (new RefreshTokenService($db))->revokeAllForUser($userId);
            \GaragePro\Utils\RateLimiter::reset("change-password:{$userId}:{$ip}");
            $this->getLogger()->info('Wachtwoord gewijzigd', ['user_id' => $userId]);
            return $this->success([
                'message' => 'Wachtwoord gewijzigd. Log opnieuw in.',
                'must_change_password' => false,
            ]);
        } catch (
            \GaragePro\Exceptions\AuthorizationException
            | \GaragePro\Exceptions\AuthenticationException $e
        ) {
            throw $e;
        } catch (\Exception $e) {
            $this->getLogger()->error('Wachtwoord wijzigen mislukt', ['error' => $e->getMessage()]);
            return $this->error('Wachtwoord wijzigen mislukt', 'AUTH_ERROR', [], 500);
        }
    }

    /**
     * Registreer een nieuwe gebruiker (alleen admin)
     */
    public function register(): Response
    {
        try {
            // Alleen admin kan nieuwe gebruikers aanmaken
            $this->requireRole('admin');

            $data = $this->getRequest()->getJson();
            if ($unknownError = $this->unknownFieldsError($data, ['email', 'password', 'name', 'role'])) {
                return $unknownError;
            }
            $email = is_string($data['email'] ?? null) ? trim($data['email']) : null;
            $password = is_string($data['password'] ?? null) ? $data['password'] : null;
            $name = is_string($data['name'] ?? null) ? trim($data['name']) : null;
            $role = is_string($data['role'] ?? null) ? $data['role'] : 'monteur';
            if (array_key_exists('role', $data) && !is_string($data['role'])) {
                $role = '';
            }

            // Validatie
            $errors = [];
            if (!$email) {
                $errors[] = 'Email is verplicht';
            }
            if (!$password) {
                $errors[] = 'Wachtwoord is verplicht';
            }
            if (!$name) {
                $errors[] = 'Naam is verplicht';
            }
            if ($password) {
                $errors = array_merge(
                    $errors,
                    \GaragePro\Utils\PasswordPolicy::errors($password)
                );
            }
            if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Ongeldig email adres';
            }
            if ($name && mb_strlen($name) > 100) {
                $errors[] = 'Naam mag maximaal 100 tekens bevatten';
            }
            if ($email && mb_strlen($email) > 255) {
                $errors[] = 'Email mag maximaal 255 tekens bevatten';
            }

            $allowedRoles = ['admin', 'monteur', 'receptie', 'boekhouding'];
            if (!in_array($role, $allowedRoles)) {
                $errors[] = 'Ongeldige rol. Kies uit: ' . implode(', ', $allowedRoles);
            }

            if (!empty($errors)) {
                return $this->validationError($errors);
            }

            $db = Database::getInstance();

            // Check of email al bestaat
            $checkStmt = $db->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
            $checkStmt->execute([':email' => $email]);
            if ($checkStmt->fetch()) {
                return $this->error('Dit email adres is al geregistreerd', 'DUPLICATE_EMAIL', [], 409);
            }

            // Hash wachtwoord en sla op
            $passwordHash = $this->auth->hashPassword($password);

            $insertStmt = $db->prepare(
                'INSERT INTO users (email, password_hash, name, role, is_active, must_change_password, created_at)
                 VALUES (:email, :password_hash, :name, :role, 1, 1, NOW())'
            );
            $insertStmt->execute([
                ':email' => $email,
                ':password_hash' => $passwordHash,
                ':name' => $name,
                ':role' => $role,
            ]);

            $userId = (int)$db->lastInsertId();

            // Genereer token zodat gebruiker meteen ingelogd is
            $payload = [
                'user_id' => $userId,
                'email' => $email,
                'role' => $role,
                'tv' => 0,
            ];

            $token = $this->auth->generateToken($payload);

            $this->getLogger()->info('Nieuwe gebruiker geregistreerd', ['user_id' => $userId, 'email' => $email]);

            return $this->success([
                'token' => $token,
                'user' => [
                    'user_id' => $userId,
                    'email' => $email,
                    'name' => $name,
                    'role' => $role,
                ],
            ], 201);
        } catch (
            \GaragePro\Exceptions\AuthorizationException
            | \GaragePro\Exceptions\AuthenticationException $e
        ) {
            throw $e;
        } catch (\Exception $e) {
            $this->getLogger()->error('Registratie fout', ['error' => $e->getMessage()]);
            return $this->error('Registratie mislukt', 'REGISTER_ERROR', [], 500);
        }
    }

    /**
     * Vernieuw JWT token
     */
    public function refresh(): Response
    {
        try {
            $ip = \GaragePro\Utils\SecurityHelper::getClientIp();
            $data = $this->getRequest()->getJson();
            if ($unknownError = $this->unknownFieldsError($data, ['refresh_token'])) {
                return $unknownError;
            }
            $refreshToken = $data['refresh_token'] ?? null;
            if (!$refreshToken || !is_string($refreshToken)) {
                return $this->unauthorized('Refresh token is verplicht');
            }

            // Rate limiting — max 20 verzoeken per IP per minuut
            $ip = \GaragePro\Utils\SecurityHelper::getClientIp();
            [$allowed, , $retryAfter] = \GaragePro\Utils\RateLimiter::check("refresh:{$ip}", 20, 60, failClosed: true);
            if (!$allowed) {
                return $this->error('Te veel verzoeken.', 'RATE_LIMITED', ['retry_after' => $retryAfter], 429)
                    ->setHeader('Retry-After', (string) $retryAfter);
            }

            $db = Database::getInstance();
            $result = (new RefreshTokenService($db))->rotate(
                $refreshToken,
                $_SERVER['HTTP_USER_AGENT'] ?? null,
                $ip
            );

            if ($result['status'] === 'reuse') {
                $this->getLogger()->warning(
                    'Refresh token hergebruik gedetecteerd, family ingetrokken',
                    ['user_id' => $result['user_id'] ?? null, 'ip' => $ip]
                );
                return $this->unauthorized('Ongeldig of verlopen token');
            }
            if ($result['status'] !== 'ok' || !isset($result['user_id'], $result['family_id'], $result['token'])) {
                return $this->unauthorized('Ongeldig of verlopen token');
            }

            $user = Database::fetchOne(
                'SELECT id, email, name, role, is_active, token_version, must_change_password
                 FROM users WHERE id = ? LIMIT 1',
                [$result['user_id']]
            );
            if (!$user || !$user['is_active']) {
                (new RefreshTokenService($db))->revokeFamily((string) $result['family_id']);
                return $this->unauthorized('Ongeldig of verlopen token');
            }
            if (
                \GaragePro\Config\BootGuard::passwordChangeRequired(
                    \GaragePro\Config\Config::env(),
                    !empty($user['must_change_password'])
                )
            ) {
                (new RefreshTokenService($db))->revokeFamily((string) $result['family_id']);
                return $this->error(
                    'Wijzig eerst je wachtwoord',
                    'PASSWORD_CHANGE_REQUIRED',
                    [],
                    403
                );
            }

            $token = $this->auth->generateToken([
                'user_id' => (int) $user['id'],
                'email' => $user['email'],
                'role' => $user['role'],
                'tv' => (int) ($user['token_version'] ?? 0),
            ]);

            return $this->success([
                'token' => $token,
                'refresh_token' => $result['token'],
                'expires_in' => (int) \GaragePro\Config\Config::getInstance()->get('jwt.expiration', 3600),
                'refresh_expires_in' => RefreshTokenService::TTL_SECONDS,
                'user' => [
                    'user_id' => (int) $user['id'],
                    'email' => $user['email'],
                    'name' => $user['name'],
                    'role' => $user['role'],
                ],
            ]);
        } catch (\Exception $e) {
            return $this->error('Token vernieuwing mislukt', 'AUTH_ERROR', [], 401);
        }
    }

    /**
     * GET /api/v1/auth/me — Huidige gebruiker (vers uit de database,
     * niet alleen uit het token, zodat rol/deactivatie actueel is).
     */
    public function me(): Response
    {
        $auth = $this->requireAuth();
        $user = Database::fetchOne(
            'SELECT id, email, name, role, is_active, must_change_password, created_at
             FROM users WHERE id = ? LIMIT 1',
            [(int) ($auth['user_id'] ?? 0)]
        );
        if (!$user || !$user['is_active']) {
            return $this->error('Gebruiker niet gevonden of gedeactiveerd', 'AUTH_ERROR', [], 401);
        }
        $user['id'] = (int) $user['id'];
        $user['is_active'] = (bool) $user['is_active'];
        $user['two_factor_enabled'] = (new TwoFactorService(Database::getInstance()))
            ->isEnabled((int) $user['id']);
        // Frontend-contract: toon demo-banner/verberg geblokkeerde acties.
        $user['demo_mode'] = \GaragePro\Config\DemoMode::enabled();
        $user['must_change_password'] = (bool) ($user['must_change_password'] ?? false);
        $user['password_change_required'] = \GaragePro\Config\BootGuard::passwordChangeRequired(
            \GaragePro\Config\Config::env(),
            $user['must_change_password']
        );
        return $this->success($user);
    }

    /**
     * Uitloggen
     */
    public function logout(): Response
    {
        try {
            $data = $this->getRequest()->getJson();
            if ($unknownError = $this->unknownFieldsError($data, ['refresh_token'])) {
                return $unknownError;
            }
            $refreshToken = $data['refresh_token'] ?? null;
            if ($refreshToken && is_string($refreshToken)) {
                (new RefreshTokenService(Database::getInstance()))->revokeByToken($refreshToken);
            }
        } catch (\Exception $e) {
            $this->getLogger()->warning('Logout refresh-revoke mislukt', ['error' => $e->getMessage()]);
        }
        return $this->success(['message' => 'Succesvol uitgelogd']);
    }
}
