<?php

declare(strict_types=1);

namespace GaragePro\Config;

/**
 * DemoMode — server-side guard voor de publieke demo (DEMO_MODE=true
 * in docker-compose.demo.yml).
 *
 * De demo-login is publiek bekend, dus de guard is deny-by-default:
 * alleen expliciet als veilig geclassificeerde mutaties (lokale
 * garageflow met fictieve data) mogen door; elke andere mutatie —
 * gebruikersbeheer, 2FA, backup/restore, migraties, credentials,
 * uitgaande mail, integraties (Peppol/Car-Pass/Sepay/Google/import),
 * automatisering/jobs, GDPR-erase, destructieve deletes — krijgt
 * 403 + code DEMO_MODE. Gevoelige GETs (backup, credentials,
 * integratie-instellingen, exports, audit-log, ...) zijn eveneens
 * geblokkeerd.
 *
 * De beslissing gebeurt op het route-template (bv.
 * /api/v1/invoices/{id}/send), nooit op regexes over het concrete
 * pad: de router accepteert parameters als [a-zA-Z0-9_.-]+ en cast
 * naar int, dus /invoices/1abc/send is factuur 1 — een \d+-regex op
 * het pad was zo te omzeilen. Een nieuwe route is automatisch
 * geblokkeerd (mutatie) tot ze hier geclassificeerd is; de
 * matrix-test (HardcoreDemoModeTest) faalt tot dat gebeurd is.
 *
 * Contract voor de frontend: GET /api/v1/auth/me en
 * GET /api/v1/health/ping geven `demo_mode: bool` terug.
 */
class DemoMode
{
    /**
     * Mutaties die in de demo mogen: "METHOD /route-template".
     *
     * @var string[]
     */
    private const ALLOWED_MUTATIONS = [
        'DELETE /api/v1/app-notifications/{id}',
        'DELETE /api/v1/car-hotel/{id}',
        'DELETE /api/v1/cashbook/{id}',
        'DELETE /api/v1/contracts/{id}',
        'DELETE /api/v1/fleet/{id}',
        'DELETE /api/v1/invoice-lines/{id}',
        'DELETE /api/v1/orders/{id}',
        'DELETE /api/v1/orders/{id}/items/{itemId}',
        'DELETE /api/v1/planning/{id}',
        'DELETE /api/v1/replacement-vehicles/{id}',
        'DELETE /api/v1/stock/{id}',
        'DELETE /api/v1/suppliers/{id}/contacts/{contactId}',
        'DELETE /api/v1/time-entries/{id}',
        'DELETE /api/v1/workorder-lines/{id}',
        'PATCH /api/v1/customers/{id}',
        'PATCH /api/v1/employees/{id}',
        'PATCH /api/v1/garage-register/{id}/lock',
        'PATCH /api/v1/orders/{id}/status',
        'PATCH /api/v1/stock/{id}',
        'PATCH /api/v1/time-entries/{id}',
        'PATCH /api/v1/vehicles/{id}',
        'PATCH /api/v1/workorders/{id}',
        'PATCH /api/v1/workorders/{id}/status',
        'POST /api/v1/app-notifications/generate',
        'POST /api/v1/app-notifications/read-all',
        'POST /api/v1/app-notifications/{id}/read',
        'POST /api/v1/auth/2fa/verify',
        'POST /api/v1/auth/login',
        'POST /api/v1/auth/logout',
        'POST /api/v1/auth/refresh',
        'POST /api/v1/car-hotel',
        'POST /api/v1/cashbook',
        'POST /api/v1/coda/import',
        'POST /api/v1/coda/statements/{id}/reconcile',
        'POST /api/v1/coda/statements/{id}/unreconcile',
        'POST /api/v1/coda/transactions/{id}/match',
        'POST /api/v1/coda/transactions/{id}/unmatch',
        'POST /api/v1/contracts',
        'POST /api/v1/customers',
        'POST /api/v1/employees',
        'POST /api/v1/fleet',
        'POST /api/v1/garage-register',
        'POST /api/v1/garage-register/{id}/correction',
        'POST /api/v1/invoice-lines',
        'POST /api/v1/invoices',
        'POST /api/v1/invoices/from-workorder/{wo_id}',
        'POST /api/v1/invoices/{id}/credit-note',
        'POST /api/v1/invoices/{id}/reverse-payment',
        'POST /api/v1/orders',
        'POST /api/v1/orders/from-workorder/{id}',
        'POST /api/v1/orders/{id}/items',
        'POST /api/v1/orders/{id}/receive',
        'POST /api/v1/peppol/validate/{id}',
        'POST /api/v1/planning',
        'POST /api/v1/portal/auth/activate',
        'POST /api/v1/portal/auth/login',
        'POST /api/v1/portal/auth/reset-password',
        'POST /api/v1/portal/change-password',
        'POST /api/v1/portal/quotes/{id}/sign',
        'POST /api/v1/public/booking',
        'POST /api/v1/public/payment',
        'POST /api/v1/replacement-vehicles',
        'POST /api/v1/stock',
        'POST /api/v1/suppliers',
        'POST /api/v1/suppliers/{id}/contacts',
        'POST /api/v1/time-entries',
        'POST /api/v1/vehicles',
        'POST /api/v1/workorder-costs/sync-all',
        'POST /api/v1/workorder-costs/{id}/sync-time',
        'POST /api/v1/workorder-lines',
        'POST /api/v1/workorder-lines/{id}/from-stock',
        'POST /api/v1/workorder-revisions',
        'POST /api/v1/workorder-revisions/{id}/approve',
        'POST /api/v1/workorder-revisions/{id}/reject',
        'POST /api/v1/workorders',
        'POST /api/v1/workorders/{id}/change-status',
        'POST /api/v1/workorders/{id}/deliver',
        'POST /api/v1/workorders/{id}/inspection',
        'PUT /api/v1/bookings/{id}',
        'PUT /api/v1/car-hotel/{id}',
        'PUT /api/v1/cashbook/{id}',
        'PUT /api/v1/contracts/{id}',
        'PUT /api/v1/customers/{id}',
        'PUT /api/v1/employees/{id}',
        'PUT /api/v1/fleet/{id}',
        'PUT /api/v1/garage-register/{id}',
        'PUT /api/v1/invoice-lines/{id}',
        'PUT /api/v1/invoices/{id}',
        'PUT /api/v1/orders/{id}',
        'PUT /api/v1/orders/{id}/items/{itemId}',
        'PUT /api/v1/planning/{id}',
        'PUT /api/v1/replacement-vehicles/{id}',
        'PUT /api/v1/settings',
        'PUT /api/v1/stock/{id}',
        'PUT /api/v1/suppliers/{id}',
        'PUT /api/v1/time-entries/{id}',
        'PUT /api/v1/vehicles/{id}',
        'PUT /api/v1/workorder-lines/{id}',
        'PUT /api/v1/workorder-revisions/{id}',
        'PUT /api/v1/workorders/{id}',
    ];

    /**
     * GETs die ook in de demo dicht blijven (credentials, exports,
     * integratie-instellingen, audit/backup/jobs).
     *
     * @var string[]
     */
    private const BLOCKED_GETS = [
        'GET /api/v1/audit-log',
        'GET /api/v1/automation/status',
        'GET /api/v1/backup/history',
        'GET /api/v1/carpass/settings',
        'GET /api/v1/carpass/status/{guid}',
        'GET /api/v1/carpass/vhr/{guid}',
        'GET /api/v1/coda/export',
        'GET /api/v1/coda/files/{id}/download',
        'GET /api/v1/coda/settings',
        'GET /api/v1/customers/{id}/gdpr-export',
        'GET /api/v1/div/settings',
        'GET /api/v1/email/status',
        'GET /api/v1/garage-register/export',
        'GET /api/v1/google/auth',
        'GET /api/v1/google/callback',
        'GET /api/v1/google/status',
        'GET /api/v1/import/backup-files',
        'GET /api/v1/import/incoming',
        'GET /api/v1/invoices/archive-export',
        'GET /api/v1/invoices/{id}/peppol-lookup',
        'GET /api/v1/jobs/failed',
        'GET /api/v1/jobs/stats',
        'GET /api/v1/migrations/status',
        'GET /api/v1/notifications/history/{type}/{id}',
        'GET /api/v1/notifications/log',
        'GET /api/v1/peppol/incoming',
        'GET /api/v1/peppol/incoming/{id}',
        'GET /api/v1/peppol/log/{id}',
        'GET /api/v1/peppol/lookup',
        'GET /api/v1/peppol/settings',
        'GET /api/v1/portal-admin/accounts',
        'GET /api/v1/portal-admin/log',
        'GET /api/v1/portal-admin/signatures/{invoiceId}',
        'GET /api/v1/reports/e-reporting',
        'GET /api/v1/sepay/settings',
        'GET /api/v1/sepay/status/{ref}',
        'GET /api/v1/sepay/transactions',
        'GET /api/v1/suppliers/{id}/credentials',
        'GET /api/v1/workorders/{id}/payment-link',
    ];

    public static function enabled(): bool
    {
        $raw = getenv('DEMO_MODE');
        if ($raw === false || $raw === '') {
            $raw = (string) ($_ENV['DEMO_MODE'] ?? '');
        }
        return in_array(strtolower(trim($raw)), ['1', 'true', 'yes', 'on'], true);
    }

    /**
     * Service-level guard voor codepaden die niet via een route
     * lopen (jobs, cron, interne calls): zelfde demo-regel als
     * GmailService/InvoiceService al hadden, nu overal toepasbaar.
     */
    public static function assertNotDemo(string $action): void
    {
        if (self::enabled()) {
            throw new \GaragePro\Exceptions\ValidationException(
                $action . ' is uitgeschakeld in de demo'
            );
        }
    }

    /** @return string[] */
    public static function allowedMutations(): array
    {
        return self::ALLOWED_MUTATIONS;
    }

    /** @return string[] */
    public static function blockedGets(): array
    {
        return self::BLOCKED_GETS;
    }

    /**
     * Pure beslissing (testbaar): null = toegestaan in demo,
     * anders de reden voor de 403. $path mag het route-template
     * (voorkeur, uit de Router) of een concreet pad zijn; concrete
     * parameters matchen op template-niveau, dus 1abc telt als id.
     *
     * @param string[] $bodyKeys sleutels uit de JSON-body (recursief)
     */
    public static function blockedReason(string $method, string $path, array $bodyKeys = []): ?string
    {
        $method = strtoupper($method);
        $path = '/' . trim($path, '/');

        if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
            foreach (self::BLOCKED_GETS as $entry) {
                [, $template] = explode(' ', $entry, 2);
                if (self::pathMatchesTemplate($path, $template)) {
                    return self::reasonFor($template);
                }
            }
            return null;
        }

        foreach (self::ALLOWED_MUTATIONS as $entry) {
            [$allowedMethod, $template] = explode(' ', $entry, 2);
            if ($allowedMethod !== $method) {
                continue;
            }
            if (!self::pathMatchesTemplate($path, $template)) {
                continue;
            }
            // Bedrijfsinstellingen mogen gespeeld worden, behalve
            // IBAN/BIC en credential-achtige velden.
            if ($template === '/api/v1/settings') {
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

        return self::reasonFor($path);
    }

    private static function reasonFor(string $path): string
    {
        return match (true) {
            str_contains($path, '/users'), str_contains($path, '/auth/register'),
            str_contains($path, '/2fa/') => 'Gebruikersbeheer is uitgeschakeld in de demo',
            str_contains($path, '/backup'), str_contains($path, '/restore') =>
                'Backup en restore zijn uitgeschakeld in de demo',
            str_contains($path, '/migrations') => 'Migraties zijn uitgeschakeld in de demo',
            str_contains($path, '/email/'), str_contains($path, '/send'),
            str_contains($path, 'notify-ready'), str_contains($path, '/notifications/'),
            str_contains($path, 'forgot-password'), str_contains($path, '/portal-admin/') =>
                'Uitgaande mail is uitgeschakeld in de demo',
            str_contains($path, '/settings'), str_contains($path, 'credentials'),
            str_contains($path, 'generate-keys') =>
                'Credential-instellingen zijn uitgeschakeld in de demo',
            str_contains($path, '/google/'), str_contains($path, '/peppol/'),
            str_contains($path, '/carpass/'), str_contains($path, '/sepay/'),
            str_contains($path, '/div/'), str_contains($path, '/import/'),
            str_contains($path, '/webhooks/') =>
                'Integraties zijn uitgeschakeld in de demo',
            str_contains($path, '/automation/'), str_contains($path, '/jobs/') =>
                'Automatisering is uitgeschakeld in de demo',
            str_contains($path, 'gdpr') => 'GDPR-acties zijn uitgeschakeld in de demo',
            default => 'Deze actie is uitgeschakeld in de demo',
        };
    }

    /**
     * Template-match: {param} matcht één padsegment, wat er ook in
     * staat (1, 1abc, bestandsnaam) — precies zoals de Router dat
     * segment aan de handler geeft.
     */
    private static function pathMatchesTemplate(string $path, string $template): bool
    {
        if ($path === $template) {
            return true;
        }
        $pathParts = explode('/', trim($path, '/'));
        $templateParts = explode('/', trim($template, '/'));
        if (count($pathParts) !== count($templateParts)) {
            return false;
        }
        foreach ($templateParts as $i => $part) {
            if (str_starts_with($part, '{') && str_ends_with($part, '}')) {
                if ($pathParts[$i] === '') {
                    return false;
                }
                continue;
            }
            if ($pathParts[$i] !== $part) {
                return false;
            }
        }
        return true;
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
