<?php

declare(strict_types=1);

namespace GaragePro\Config;

/**
 * DemoMode — server-side guard voor de publieke demo (DEMO_MODE=true
 * in docker-compose.demo.yml).
 *
 * De demo-login is publiek bekend, dus alles wat de demo kan
 * kapotmaken of misbruiken wordt server-side geblokkeerd met
 * 403 + code DEMO_MODE, ongeacht wat de frontend toont:
 * gebruikersbeheer, 2FA-wijzigingen, backup/restore, migraties,
 * credential/IBAN-instellingen en uitgaande mail. De normale
 * garageflow (klanten, werkorders, facturen, planning, ...) blijft
 * volledig speelbaar.
 *
 * Contract voor de frontend: GET /api/v1/auth/me en
 * GET /api/v1/health/ping geven `demo_mode: bool` terug.
 */
class DemoMode
{
    public static function enabled(): bool
    {
        $raw = getenv('DEMO_MODE');
        if ($raw === false || $raw === '') {
            $raw = (string) ($_ENV['DEMO_MODE'] ?? '');
        }
        return in_array(strtolower(trim($raw)), ['1', 'true', 'yes', 'on'], true);
    }

    /**
     * Pure beslissing (testbaar): null = toegestaan in demo,
     * anders de reden voor de 403.
     *
     * @param string[] $bodyKeys sleutels uit de JSON-body (recursief)
     */
    public static function blockedReason(string $method, string $path, array $bodyKeys = []): ?string
    {
        $method = strtoupper($method);
        $mutation = !in_array($method, ['GET', 'HEAD', 'OPTIONS'], true);

        // Backup-export lekt de volledige dataset: ook GET blokkeren.
        if ($path === '/api/v1/backup' || $path === '/api/v1/restore') {
            return 'Backup en restore zijn uitgeschakeld in de demo';
        }
        if (!$mutation) {
            return null;
        }
        $blockedPrefixes = [
            '/api/v1/users' => 'Gebruikersbeheer is uitgeschakeld in de demo',
            '/api/v1/migrations' => 'Migraties zijn uitgeschakeld in de demo',
            '/api/v1/automation/backup' => 'Backup is uitgeschakeld in de demo',
            '/api/v1/auth/2fa/setup' => '2FA wijzigen is uitgeschakeld in de demo',
            '/api/v1/auth/2fa/enable' => '2FA wijzigen is uitgeschakeld in de demo',
            '/api/v1/auth/2fa/disable' => '2FA wijzigen is uitgeschakeld in de demo',
            '/api/v1/email/send' => 'Uitgaande mail is uitgeschakeld in de demo',
            '/api/v1/notifications/werkorder-status' => 'Uitgaande mail is uitgeschakeld in de demo',
            '/api/v1/notifications/process-reminders' => 'Uitgaande mail is uitgeschakeld in de demo',
            '/api/v1/portal-admin/invite' => 'Uitgaande mail is uitgeschakeld in de demo',
            '/api/v1/portal-admin/request-signature' => 'Uitgaande mail is uitgeschakeld in de demo',
            '/api/v1/portal/auth/forgot-password' => 'Uitgaande mail is uitgeschakeld in de demo',
            '/api/v1/google/auth' => 'Integraties koppelen is uitgeschakeld in de demo',
            '/api/v1/google/disconnect' => 'Integraties koppelen is uitgeschakeld in de demo',
            '/api/v1/sepay/generate-keys' => 'Credential-instellingen zijn uitgeschakeld in de demo',
        ];
        foreach ($blockedPrefixes as $prefix => $reason) {
            if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                return $reason;
            }
        }
        if (preg_match('#^/api/v1/invoices/\d+/send$#', $path) === 1) {
            return 'Uitgaande mail is uitgeschakeld in de demo';
        }
        if (preg_match('#^/api/v1/workorders/\d+/notify-ready$#', $path) === 1) {
            return 'Uitgaande mail is uitgeschakeld in de demo';
        }
        // Integratie-instellingen bevatten credentials: volledig dicht.
        if (
            preg_match(
                '#^/api/v1/(peppol|sepay|div|carpass|coda)/settings$#',
                $path
            ) === 1
            || preg_match('#^/api/v1/suppliers/\d+/credentials$#', $path) === 1
        ) {
            return 'Credential-instellingen zijn uitgeschakeld in de demo';
        }
        // Bedrijfsinstellingen mogen gespeeld worden, behalve
        // IBAN/BIC en credential-achtige velden.
        if ($path === '/api/v1/settings') {
            foreach ($bodyKeys as $key) {
                if (
                    preg_match(
                        '/^(iban|bic)$|pass|secret|token|api[_-]?key|credential|private/i',
                        $key
                    ) === 1
                ) {
                    return 'IBAN/credential-instellingen zijn uitgeschakeld in de demo';
                }
            }
        }
        return null;
    }

    /**
     * Alle sleutels uit een (geneste) JSON-body.
     *
     * @param array<string, mixed> $data
     * @return string[]
     */
    public static function bodyKeys(array $data): array
    {
        $keys = [];
        foreach ($data as $key => $value) {
            $keys[] = (string) $key;
            if (is_array($value)) {
                $keys = array_merge($keys, self::bodyKeys($value));
            }
        }
        return $keys;
    }
}
