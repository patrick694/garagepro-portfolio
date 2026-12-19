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

            // Rate limiting — max 5 pogingen per IP per 5 minuten (atomisch, DB-backed)
            $ip = \GaragePro\Utils\SecurityHelper::getClientIp();
            [$allowed, , $retryAfter] = \GaragePro\Utils\RateLimiter::check("login:{$ip}", 5, 300, failClosed: true);
            if (!$allowed) {
                $this->getLogger()->warning('Rate limit bereikt voor login', ['ip' => $ip]);
                return $this->error(
                    'Te veel inlogpogingen. Probeer over ' . ceil($retryAfter / 60) . ' minuten opnieuw.',
                    'RATE_LIMITED',
                    ['retry_after' => $retryAfter],
                    429
                )->setHeader('Retry-After', (string) $retryAfter);
            }

            // Zoek gebruiker in database
            $db = Database::getInstance();
            $stmt = $db->prepare('SELECT id, email, password_hash, name, role, is_active, token_version FROM users WHERE email = :email LIMIT 1');
            $stmt->execute([':email' => $email]);
            $user = $stmt->fetch(\PDO::FETCH_ASSOC);

            [$allowedEmail, , $retryAfterEmail] = \GaragePro\Utils\RateLimiter::check(
                'login-email:' . strtolower($email),
                10,
                300,
                failClosed: true
            );
            if (!$allowedEmail) {
                return $this->error(
                    'Te veel inlogpogingen. Probeer later opnieuw.',
                    'RATE_LIMITED',
                    ['retry_after' => $retryAfterEmail],
                    429
                )->setHeader('Retry-After', (string) $retryAfterEmail);
            }
            // Dummy-hash verify bij onbekend/inactief: uniforme fout + timing
            $hash = $user['password_hash'] ?? '$2y$12$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';
            $passwordOk = $this->auth->verifyPassword($password, $hash);
            if (!$user || !$user['is_active'] || !$passwordOk) {
                $this->getLogger()->warning('Ongeldig wachtwoord', ['email' => $email]);
                return $this->error('Ongeldige inloggegevens', 'AUTH_ERROR', [], 401);
            }

            // Wachtwoord klopt: rate-limit tellers resetten (ook de
            // per-email teller, anders sluit een legitieme gebruiker
            // zichzelf buiten na 10 geslaagde logins in 5 min).
            \GaragePro\Utils\RateLimiter::reset("login:{$ip}");
            \GaragePro\Utils\RateLimiter::reset('login-email:' . strtolower($email));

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
        $token = $this->auth->generateToken([
            'user_id' => (int) $user['id'],
            'email' => $user['email'],
            'role' => $user['role'],
            'tv' => (int) ($user['token_version'] ?? 0),
        ]);
        $refresh = (new RefreshTokenService($db))->issue(
            (int) $user['id'],
            $_SERVER['HTTP_USER_AGENT'] ?? null,
            $ip
        );
        $this->getLogger()->info('Gebruiker ingelogd', ['user_id' => $user['id'], 'email' => $user['email']]);
        return $this->success([
            'token' => $token,
            'refresh_token' => $refresh['token'],
            'expires_in' => (int) \GaragePro\Config\Config::getInstance()->get('jwt.expiration', 3600),
            'refresh_expires_in' => RefreshTokenService::TTL_SECONDS,
            'user' => [
                'user_id' => (int) $user['id'],
                'email' => $user['email'],
                'name' => $user['name'],
                'role' => $user['role'],
            ],
        ], 200);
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
            if ($password && strlen($password) < 8) {
                $errors[] = 'Wachtwoord moet minstens 8 tekens bevatten';
            }
            if ($password && !preg_match('/[A-Z]/', $password)) {
                $errors[] = 'Wachtwoord moet minstens 1 hoofdletter bevatten';
            }
            if ($password && !preg_match('/[0-9]/', $password)) {
                $errors[] = 'Wachtwoord moet minstens 1 cijfer bevatten';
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
                'INSERT INTO users (email, password_hash, name, role, is_active, created_at) 
                 VALUES (:email, :password_hash, :name, :role, 1, NOW())'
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
                'SELECT id, email, name, role, is_active, token_version FROM users WHERE id = ? LIMIT 1',
                [$result['user_id']]
            );
            if (!$user || !$user['is_active']) {
                (new RefreshTokenService($db))->revokeFamily((string) $result['family_id']);
                return $this->unauthorized('Ongeldig of verlopen token');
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
            'SELECT id, email, name, role, is_active, created_at FROM users WHERE id = ? LIMIT 1',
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
