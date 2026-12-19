<?php

declare(strict_types=1);

namespace GaragePro\Core;

use GaragePro\Config\Config;
use GaragePro\Exceptions\AuthenticationException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;

/**
 * JWT Authentication Handler
 */
class Auth
{
    private Logger $logger;

    public function __construct()
    {
        $this->logger = new Logger();
    }

    /**
     * Generate JWT token
     */
    public function generateToken(array $payload, ?int $expiresIn = null): string
    {
        try {
            $config = Config::getInstance();

            $expiresIn = $expiresIn ?? $config->get('jwt.expiration', 3600);
            $secret = $config->get('jwt.secret');
            $algorithm = $config->get('jwt.algorithm', 'HS256');

            $payload['iat'] = time();
            $payload['jti'] = bin2hex(random_bytes(16));
            $payload['iss'] = 'garagepro';
            $payload['aud'] = !empty($payload['portal']) ? 'garagepro-portal' : 'garagepro-staff';
            $payload['exp'] = time() + $expiresIn;

            $token = JWT::encode($payload, $secret, $algorithm);

            $this->logger->info('Token generated', [
                'user_id' => $payload['user_id'] ?? null,
                'expires_in' => $expiresIn,
            ]);

            return $token;
        } catch (\Exception $e) {
            $this->logger->error('Token generation failed', [
                'error' => $e->getMessage(),
            ]);
            throw new AuthenticationException('Failed to generate token');
        }
    }

    /**
     * Verify JWT token
     */
    public function verifyToken(string $token): ?array
    {
        try {
            $config = Config::getInstance();
            $secret = $config->get('jwt.secret');
            $algorithm = $config->get('jwt.algorithm', 'HS256');

            $decoded = JWT::decode($token, new Key($secret, $algorithm));
            $payload = (array) $decoded;

            // iss/aud werden bij uitgifte gezet maar nooit gecontroleerd:
            // een token van een andere uitgifte met hetzelfde secret
            // (of zonder claims) werd gewoon geaccepteerd.
            $aud = $payload['aud'] ?? null;
            if (
                ($payload['iss'] ?? null) !== 'garagepro'
                || !in_array($aud, ['garagepro-staff', 'garagepro-portal'], true)
            ) {
                $this->logger->warning('Token verification failed: iss/aud mismatch');
                return null;
            }

            return $payload;
        } catch (\Exception $e) {
            $this->logger->warning('Token verification failed', [
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * Refresh token — verify user still exists and is active
     */
    public function refreshToken(string $token): ?string
    {
        $payload = $this->verifyToken($token);

        if (!$payload) {
            return null;
        }

        // Verify user still exists and is active in the database
        $userId = $payload['user_id'] ?? null;
        if (!$userId) {
            return null;
        }

        try {
            $user = Database::fetchOne(
                'SELECT id, email, role, is_active, token_version FROM users WHERE id = ? LIMIT 1',
                [$userId]
            );

            if (!$user || !$user['is_active']) {
                $this->logger->warning('Token refresh denied: user inactive or not found', ['user_id' => $userId]);
                return null;
            }

            // Use current DB values (role may have changed)
            $newPayload = [
                'user_id' => (int) $user['id'],
                'email' => $user['email'],
                'role' => $user['role'],
                'tv' => (int) ($user['token_version'] ?? 0),
            ];

            $config = Config::getInstance();
            $newExpiration = $config->get('jwt.expiration', 3600);

            return $this->generateToken($newPayload, $newExpiration);
        } catch (\Exception $e) {
            $this->logger->error('Token refresh DB check failed', ['error' => $e->getMessage()]);
            return null;
        }
    }

    /**
     * Hash password
     */
    public function hashPassword(string $password): string
    {
        return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    }

    /**
     * Verify password
     */
    public function verifyPassword(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    /**
     * Generate API key
     */
    public function generateApiKey(): string
    {
        return bin2hex(random_bytes(32));
    }

    /**
     * Hash API key
     */
    public function hashApiKey(string $key): string
    {
        return hash('sha256', $key);
    }
}
