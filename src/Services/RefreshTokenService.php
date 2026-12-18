<?php

declare(strict_types=1);

namespace GaragePro\Services;

use PDO;

/**
 * Refresh-token rotatie met diefstal-detectie.
 *
 * Refresh tokens zijn opaque (random 32 bytes); alleen de SHA-256 hash
 * staat in de DB. Elke refresh roteert: oude token wordt ingetrokken en
 * vervangen door een nieuwe in dezelfde "family". Wordt een al
 * ingetrokken token opnieuw aangeboden, dan is dat een teken van
 * diefstal en wordt de hele family ingetrokken.
 */
class RefreshTokenService
{
    public const TTL_SECONDS = 2592000; // 30 dagen (sliding)
    public const ABSOLUTE_TTL_SECONDS = 7776000; // 90 dagen vanaf login, daarna opnieuw inloggen

    public function __construct(private PDO $db)
    {
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Geef een nieuwe refresh token uit (nieuwe family, bv. bij login).
     *
     * @return array{token: string, family_id: string, expires_at: string}
     */
    public function issue(int $userId, ?string $userAgent = null, ?string $ip = null): array
    {
        $familyId = bin2hex(random_bytes(16));
        $token = $this->insert($userId, $familyId, $userAgent, $ip);
        return ['token' => $token, 'family_id' => $familyId, 'expires_at' => $this->expiry()];
    }

    /**
     * Roteer een refresh token.
     *
     * @return array{status: string, user_id?: int, token?: string, family_id?: string, expires_at?: string}
     *         status: ok | invalid | expired | reuse
     */
    public function rotate(string $plain, ?string $userAgent = null, ?string $ip = null): array
    {
        $row = $this->findByToken($plain);
        if ($row === null) {
            return ['status' => 'invalid'];
        }

        if (!empty($row['revoked_at'])) {
            // Hergebruik van een ingetrokken token: mogelijke diefstal.
            $this->revokeFamily((string) $row['family_id']);
            return ['status' => 'reuse', 'user_id' => (int) $row['user_id']];
        }

        if (strtotime((string) $row['expires_at']) <= time()) {
            $this->revokeById((int) $row['id']);
            return ['status' => 'expired', 'user_id' => (int) $row['user_id']];
        }

        // Absolute cap: sliding renewal mag een family niet eeuwig
        // verlengen; na 90 dagen vanaf de eerste token is herlogin nodig.
        $familyStart = $this->familyStart((string) $row['family_id']);
        $absoluteExpiry = $familyStart + self::ABSOLUTE_TTL_SECONDS;
        if ($absoluteExpiry <= time()) {
            $this->revokeFamily((string) $row['family_id']);
            return ['status' => 'expired', 'user_id' => (int) $row['user_id']];
        }
        $newExpiry = min(time() + self::TTL_SECONDS, $absoluteExpiry);

        $this->db->beginTransaction();
        try {
            $newToken = $this->insert((int) $row['user_id'], (string) $row['family_id'], $userAgent, $ip, $newExpiry);
            $newId = (int) $this->db->lastInsertId();

            // Atomair intrekken: alleen als nog niet ingetrokken (race = hergebruik)
            $stmt = $this->db->prepare(
                'UPDATE refresh_tokens SET revoked_at = ?, replaced_by = ? WHERE id = ? AND revoked_at IS NULL'
            );
            $stmt->execute([$this->now(), $newId, (int) $row['id']]);
            if ($stmt->rowCount() === 0) {
                $this->db->rollBack();
                $this->revokeFamily((string) $row['family_id']);
                return ['status' => 'reuse', 'user_id' => (int) $row['user_id']];
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }

        return [
            'status' => 'ok',
            'user_id' => (int) $row['user_id'],
            'token' => $newToken,
            'family_id' => (string) $row['family_id'],
            'expires_at' => date('Y-m-d H:i:s', $newExpiry),
        ];
    }

    /**
     * Trek de hele family van deze token in (logout). Idempotent.
     */
    public function revokeByToken(string $plain): bool
    {
        $row = $this->findByToken($plain);
        if ($row === null) {
            return false;
        }
        $this->revokeFamily((string) $row['family_id']);
        return true;
    }

    /**
     * Trek alle refresh tokens van een gebruiker in (wachtwoord-/
     * rolwijziging, deactivatie, verwijdering): bestaande sessies
     * kunnen daarna niet meer vernieuwd worden.
     */
    public function revokeAllForUser(int $userId): int
    {
        $stmt = $this->db->prepare(
            'UPDATE refresh_tokens SET revoked_at = ? WHERE user_id = ? AND revoked_at IS NULL'
        );
        $stmt->execute([$this->now(), $userId]);
        return $stmt->rowCount();
    }

    public function revokeFamily(string $familyId): void
    {
        $stmt = $this->db->prepare(
            'UPDATE refresh_tokens SET revoked_at = ? WHERE family_id = ? AND revoked_at IS NULL'
        );
        $stmt->execute([$this->now(), $familyId]);
    }

    /** @return array<string, mixed>|null */
    private function findByToken(string $plain): ?array
    {
        if ($plain === '') {
            return null;
        }
        $stmt = $this->db->prepare('SELECT * FROM refresh_tokens WHERE token_hash = ? LIMIT 1');
        $stmt->execute([self::hash($plain)]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    private function familyStart(string $familyId): int
    {
        $stmt = $this->db->prepare(
            'SELECT MIN(created_at) FROM refresh_tokens WHERE family_id = ?'
        );
        $stmt->execute([$familyId]);
        $min = $stmt->fetchColumn();
        $ts = is_string($min) ? strtotime($min) : false;
        return $ts === false ? time() : $ts;
    }

    private function insert(
        int $userId,
        string $familyId,
        ?string $userAgent,
        ?string $ip,
        ?int $expiryTs = null
    ): string {
        $token = bin2hex(random_bytes(32));
        $stmt = $this->db->prepare(
            'INSERT INTO refresh_tokens
                (user_id, token_hash, family_id, expires_at, user_agent, ip_address, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $userId,
            self::hash($token),
            $familyId,
            $expiryTs !== null ? date('Y-m-d H:i:s', $expiryTs) : $this->expiry(),
            $userAgent !== null ? substr($userAgent, 0, 255) : null,
            $ip,
            $this->now(),
        ]);
        return $token;
    }

    private function revokeById(int $id): void
    {
        $stmt = $this->db->prepare(
            'UPDATE refresh_tokens SET revoked_at = ? WHERE id = ? AND revoked_at IS NULL'
        );
        $stmt->execute([$this->now(), $id]);
    }

    private function now(): string
    {
        return date('Y-m-d H:i:s');
    }

    private function expiry(): string
    {
        return date('Y-m-d H:i:s', time() + self::TTL_SECONDS);
    }
}
