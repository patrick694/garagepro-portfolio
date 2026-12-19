<?php

declare(strict_types=1);

namespace GaragePro\Services;

use GaragePro\Utils\Crypto;
use PDO;

/**
 * TwoFactorService — TOTP-2FA per gebruiker (v41).
 *
 * - Secret versleuteld at rest via Crypto (sodium secretbox, zoals
 *   bestaande credentials). Setup bewaart een *pending* secret;
 *   pas na een geldige code (enable) wordt 2FA actief en worden
 *   recovery codes gegenereerd (alleen hashes in de DB, plaintext
 *   één keer in de enable-response).
 * - Login-challenge: opaque token (32 random bytes), alleen de
 *   SHA-256 hash in de DB, 5 minuten geldig, max 5 pogingen,
 *   éénmalig bruikbaar. Verifiëren kan met TOTP of recovery code.
 * - Replay: last_used_counter voorkomt hergebruik van dezelfde
 *   TOTP-code binnen het geldigheidsvenster.
 * - Admin-reset en enable/disable worden in security_audit_log
 *   gelogd (actor + target + ip).
 */
class TwoFactorService
{
    public const CHALLENGE_TTL_SECONDS = 300;
    public const CHALLENGE_MAX_ATTEMPTS = 5;

    public function __construct(private PDO $db)
    {
    }

    /** @return array{enabled: bool, recovery_codes_remaining: int, pending: bool} */
    public function status(int $userId): array
    {
        $row = $this->row($userId);
        $remaining = 0;
        if ($row !== null && !empty($row['enabled_at'])) {
            $stmt = $this->db->prepare(
                'SELECT COUNT(*) FROM two_factor_recovery_codes WHERE user_id = ? AND used_at IS NULL'
            );
            $stmt->execute([$userId]);
            $remaining = (int) $stmt->fetchColumn();
        }
        return [
            'enabled' => $row !== null && !empty($row['enabled_at']),
            'recovery_codes_remaining' => $remaining,
            'pending' => $row !== null && empty($row['enabled_at']) && !empty($row['pending_secret_encrypted']),
        ];
    }

    public function isEnabled(int $userId): bool
    {
        $row = $this->row($userId);
        return $row !== null && !empty($row['enabled_at']) && !empty($row['secret_encrypted']);
    }

    /**
     * Start setup: genereer pending secret. Overschrijft een vorige
     * pending setup, maar nooit een actieve 2FA (eerst uitschakelen).
     *
     * @return array{status: string, secret: ?string, otpauth_url: ?string}
     *         status: ok | already_enabled
     */
    public function setup(int $userId, string $accountEmail, string $issuer = 'GaragePro'): array
    {
        if ($this->isEnabled($userId)) {
            return ['status' => 'already_enabled', 'secret' => null, 'otpauth_url' => null];
        }
        $secret = TotpService::generateSecret();
        $encrypted = Crypto::encrypt($secret);
        // SQLite (tests) kent geen ON DUPLICATE KEY; val terug op REPLACE-achtig pad.
        try {
            $this->db->prepare(
                'INSERT INTO user_two_factor (user_id, pending_secret_encrypted, created_at, updated_at)
                 VALUES (?, ?, NOW(), NOW())
                 ON DUPLICATE KEY UPDATE pending_secret_encrypted = VALUES(pending_secret_encrypted),
                     updated_at = NOW()'
            )->execute([$userId, $encrypted]);
        } catch (\PDOException) {
            $this->db->prepare(
                'INSERT OR REPLACE INTO user_two_factor
                    (user_id, pending_secret_encrypted, created_at, updated_at)
                 VALUES (?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)'
            )->execute([$userId, $encrypted]);
        }
        return [
            'status' => 'ok',
            'secret' => $secret,
            'otpauth_url' => TotpService::otpauthUrl($issuer, $accountEmail, $secret),
        ];
    }

    /**
     * Activeer 2FA met een geldige code op het pending secret.
     *
     * @return array{status: string, recovery_codes: string[]}
     *         status: ok | no_pending | invalid_code | already_enabled
     */
    public function enable(int $userId, string $code, ?string $ip = null): array
    {
        $row = $this->row($userId);
        if ($row !== null && !empty($row['enabled_at'])) {
            return ['status' => 'already_enabled', 'recovery_codes' => []];
        }
        if ($row === null || empty($row['pending_secret_encrypted'])) {
            return ['status' => 'no_pending', 'recovery_codes' => []];
        }
        $secret = Crypto::decrypt((string) $row['pending_secret_encrypted']);
        if ($secret === null || $secret === '') {
            return ['status' => 'no_pending', 'recovery_codes' => []];
        }
        $counter = TotpService::verify($secret, $code);
        if ($counter === null) {
            return ['status' => 'invalid_code', 'recovery_codes' => []];
        }
        $recoveryCodes = TotpService::generateRecoveryCodes();
        $this->db->beginTransaction();
        try {
            $this->db->prepare(
                'UPDATE user_two_factor
                 SET secret_encrypted = pending_secret_encrypted,
                     pending_secret_encrypted = NULL,
                     enabled_at = NOW(), last_used_counter = ?, updated_at = NOW()
                 WHERE user_id = ?'
            )->execute([$counter, $userId]);
            $this->db->prepare('DELETE FROM two_factor_recovery_codes WHERE user_id = ?')
                ->execute([$userId]);
            $insert = $this->db->prepare(
                'INSERT INTO two_factor_recovery_codes (user_id, code_hash, created_at)
                 VALUES (?, ?, NOW())'
            );
            foreach ($recoveryCodes as $recoveryCode) {
                $insert->execute([$userId, TotpService::hashRecoveryCode($recoveryCode)]);
            }
            $this->audit($userId, $userId, 'two_factor_enabled', $ip);
            $this->bumpTokenVersion($userId);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
        return ['status' => 'ok', 'recovery_codes' => $recoveryCodes];
    }

    /**
     * Schakel 2FA uit. Caller verifieert het wachtwoord; hier wordt
     * de TOTP-code (of een recovery code) gecontroleerd.
     *
     * @return array{status: string} ok | not_enabled | invalid_code
     */
    public function disable(int $userId, string $code, ?string $ip = null): array
    {
        if (!$this->isEnabled($userId)) {
            return ['status' => 'not_enabled'];
        }
        if (!$this->verifyCode($userId, $code)) {
            return ['status' => 'invalid_code', 'recovery_codes' => []];
        }
        $this->clear($userId);
        $this->audit($userId, $userId, 'two_factor_disabled', $ip);
        $this->bumpTokenVersion($userId);
        return ['status' => 'ok'];
    }

    /**
     * Admin-reset: verwijder 2FA van een gebruiker (bv. telefoon kwijt).
     * Altijd met audit-log; de gebruiker moet daarna opnieuw instellen.
     */
    public function adminReset(int $actorUserId, int $targetUserId, ?string $ip = null): void
    {
        $this->clear($targetUserId);
        $this->audit($actorUserId, $targetUserId, 'two_factor_admin_reset', $ip);
        $this->bumpTokenVersion($targetUserId);
    }

    /** Maak een login-challenge na geslaagde wachtwoordcontrole. */
    public function createChallenge(int $userId): string
    {
        // Oude open challenges van deze gebruiker intrekken: alleen de
        // nieuwste login-poging telt.
        $this->db->prepare(
            'UPDATE two_factor_challenges SET used_at = NOW()
             WHERE user_id = ? AND used_at IS NULL'
        )->execute([$userId]);
        $token = bin2hex(random_bytes(32));
        $this->db->prepare(
            'INSERT INTO two_factor_challenges (user_id, token_hash, expires_at, attempts, created_at)
             VALUES (?, ?, ?, 0, NOW())'
        )->execute([
            $userId,
            hash('sha256', $token),
            date('Y-m-d H:i:s', time() + self::CHALLENGE_TTL_SECONDS),
        ]);
        return $token;
    }

    /**
     * Verifieer een challenge met TOTP- of recovery-code.
     *
     * @return array{status: string, user_id: ?int}
     *         status: ok | invalid | expired | too_many_attempts
     */
    public function verifyChallenge(string $challengeToken, string $code): array
    {
        if ($challengeToken === '') {
            return ['status' => 'invalid', 'user_id' => null];
        }
        $stmt = $this->db->prepare(
            'SELECT * FROM two_factor_challenges WHERE token_hash = ? LIMIT 1'
        );
        $stmt->execute([hash('sha256', $challengeToken)]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false || !empty($row['used_at'])) {
            return ['status' => 'invalid', 'user_id' => null];
        }
        if (strtotime((string) $row['expires_at']) <= time()) {
            $this->consumeChallenge((int) $row['id']);
            return ['status' => 'expired', 'user_id' => null];
        }
        if ((int) $row['attempts'] >= self::CHALLENGE_MAX_ATTEMPTS) {
            $this->consumeChallenge((int) $row['id']);
            return ['status' => 'too_many_attempts', 'user_id' => null];
        }
        $userId = (int) $row['user_id'];
        // Claim de poging atomair vóór het verifiëren: parallelle
        // verzoeken lazen anders allemaal attempts=0 en konden samen
        // ver boven het maximum raden.
        $claim = $this->db->prepare(
            'UPDATE two_factor_challenges SET attempts = attempts + 1
             WHERE id = ? AND used_at IS NULL AND attempts < ?'
        );
        $claim->execute([(int) $row['id'], self::CHALLENGE_MAX_ATTEMPTS]);
        if ($claim->rowCount() === 0) {
            $this->consumeChallenge((int) $row['id']);
            return ['status' => 'too_many_attempts', 'user_id' => null];
        }
        if (!$this->verifyCode($userId, $code)) {
            $attempts = (int) $row['attempts'] + 1;
            if ($attempts >= self::CHALLENGE_MAX_ATTEMPTS) {
                $this->consumeChallenge((int) $row['id']);
                return ['status' => 'too_many_attempts', 'user_id' => null];
            }
            return ['status' => 'invalid', 'user_id' => null];
        }
        // Eénmalig: atomair consumeren, race = ongeldig.
        $consume = $this->db->prepare(
            'UPDATE two_factor_challenges SET used_at = NOW() WHERE id = ? AND used_at IS NULL'
        );
        $consume->execute([(int) $row['id']]);
        if ($consume->rowCount() === 0) {
            return ['status' => 'invalid', 'user_id' => null];
        }
        return ['status' => 'ok', 'user_id' => $userId];
    }

    /**
     * Controleer TOTP (met replay-bescherming) of recovery code
     * (éénmalig: wordt bij gebruik gemarkeerd).
     */
    public function verifyCode(int $userId, string $code): bool
    {
        $row = $this->row($userId);
        if ($row === null || empty($row['enabled_at']) || empty($row['secret_encrypted'])) {
            return false;
        }
        $secret = Crypto::decrypt((string) $row['secret_encrypted']);
        if ($secret !== null && $secret !== '') {
            $counter = TotpService::verify($secret, $code);
            if ($counter !== null) {
                // Atomair claimen: twee gelijktijdige verzoeken met
                // dezelfde code mogen niet allebei slagen (check-then-
                // set op last_used_counter was een race).
                $claim = $this->db->prepare(
                    'UPDATE user_two_factor SET last_used_counter = ?
                     WHERE user_id = ?
                       AND (last_used_counter IS NULL OR last_used_counter < ?)'
                );
                $claim->execute([$counter, $userId, $counter]);
                return $claim->rowCount() > 0;
            }
        }
        if (TotpService::isRecoveryCodeFormat($code)) {
            $stmt = $this->db->prepare(
                'UPDATE two_factor_recovery_codes SET used_at = NOW()
                 WHERE user_id = ? AND code_hash = ? AND used_at IS NULL'
            );
            $stmt->execute([$userId, TotpService::hashRecoveryCode($code)]);
            return $stmt->rowCount() > 0;
        }
        return false;
    }

    /**
     * 2FA-wijziging maakt bestaande access-JWTs ongeldig en trekt
     * refresh-families in; de controller geeft daarna verse tokens
     * uit aan de sessie die de wijziging zelf deed.
     */
    private function bumpTokenVersion(int $userId): void
    {
        $this->db->prepare(
            'UPDATE users SET token_version = token_version + 1 WHERE id = ?'
        )->execute([$userId]);
        (new RefreshTokenService($this->db))->revokeAllForUser($userId);
    }

    private function clear(int $userId): void
    {
        $this->db->beginTransaction();
        try {
            $this->db->prepare('DELETE FROM two_factor_recovery_codes WHERE user_id = ?')
                ->execute([$userId]);
            $this->db->prepare(
                'UPDATE two_factor_challenges SET used_at = NOW()
                 WHERE user_id = ? AND used_at IS NULL'
            )->execute([$userId]);
            $this->db->prepare('DELETE FROM user_two_factor WHERE user_id = ?')
                ->execute([$userId]);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    private function consumeChallenge(int $id): void
    {
        $this->db->prepare(
            'UPDATE two_factor_challenges SET used_at = NOW() WHERE id = ? AND used_at IS NULL'
        )->execute([$id]);
    }

    private function audit(int $actorUserId, int $targetUserId, string $action, ?string $ip): void
    {
        try {
            $this->db->prepare(
                'INSERT INTO security_audit_log (actor_user_id, target_user_id, action, ip_address, created_at)
                 VALUES (?, ?, ?, ?, NOW())'
            )->execute([$actorUserId, $targetUserId, $action, $ip]);
        } catch (\Throwable) {
            // Audit mag de hoofdflow niet breken vóór migratie v41;
            // na de migratie bestaat de tabel altijd.
            error_log('[TwoFactor] audit-log mislukt voor actie ' . $action);
        }
    }

    /** @return array<string, mixed>|null */
    private function row(int $userId): ?array
    {
        try {
            $stmt = $this->db->prepare('SELECT * FROM user_two_factor WHERE user_id = ? LIMIT 1');
            $stmt->execute([$userId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return $row === false ? null : $row;
        } catch (\PDOException) {
            // Tabel bestaat nog niet (pre-v41 DB): 2FA is dan uit.
            return null;
        }
    }
}
