<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Config\DemoMode;
use GaragePro\Utils\SecurityHelper;
use PHPUnit\Framework\TestCase;

/**
 * Hardcore batch 1: DEMO_MODE deny-by-default op route-template +
 * CF-Connecting-IP alleen in expliciete Cloudflare-modus.
 *
 * De matrix hieronder classificeert ELKE route. Een nieuwe route
 * zonder classificatie laat deze test falen (en is in de demo
 * automatisch geblokkeerd als het een mutatie is) tot iemand bewust
 * beslist dat ze veilig is met een publieke demo-login.
 */
class HardcoreDemoModeTest extends TestCase
{
    /** @var array<string, string> "METHOD /template" => allowed|blocked in demo */
    private const MATRIX = [
        'DELETE /api/v1/app-notifications/{id}' => 'allowed',
        'DELETE /api/v1/car-hotel/{id}' => 'allowed',
        'DELETE /api/v1/cashbook/{id}' => 'allowed',
        'DELETE /api/v1/coda/files/{id}' => 'blocked',
        'DELETE /api/v1/contracts/{id}' => 'allowed',
        'DELETE /api/v1/customers/{id}' => 'blocked',
        'DELETE /api/v1/employees/{id}' => 'blocked',
        'DELETE /api/v1/fleet/{id}' => 'allowed',
        'DELETE /api/v1/garage-register/{id}' => 'blocked',
        'DELETE /api/v1/google/disconnect' => 'blocked',
        'DELETE /api/v1/invoice-lines/{id}' => 'allowed',
        'DELETE /api/v1/invoices/{id}' => 'blocked',
        'DELETE /api/v1/invoices/{id}/payment-link' => 'blocked',
        'DELETE /api/v1/jobs/purge' => 'blocked',
        'DELETE /api/v1/orders/{id}' => 'allowed',
        'DELETE /api/v1/orders/{id}/items/{itemId}' => 'allowed',
        'DELETE /api/v1/planning/{id}' => 'allowed',
        'DELETE /api/v1/portal-admin/accounts/{id}' => 'blocked',
        'DELETE /api/v1/replacement-vehicles/{id}' => 'allowed',
        'DELETE /api/v1/stock/{id}' => 'allowed',
        'DELETE /api/v1/suppliers/{id}' => 'blocked',
        'DELETE /api/v1/suppliers/{id}/contacts/{contactId}' => 'allowed',
        'DELETE /api/v1/time-entries/{id}' => 'allowed',
        'DELETE /api/v1/users/{id}' => 'blocked',
        'DELETE /api/v1/vehicles/{id}' => 'blocked',
        'DELETE /api/v1/workorder-lines/{id}' => 'allowed',
        'DELETE /api/v1/workorder-revisions/{id}' => 'blocked',
        'DELETE /api/v1/workorders/{id}' => 'blocked',
        'GET /api/v1/app-notifications' => 'allowed',
        'GET /api/v1/app-notifications/unread-count' => 'allowed',
        'GET /api/v1/audit-log' => 'blocked',
        'GET /api/v1/auth/2fa/status' => 'allowed',
        'GET /api/v1/auth/me' => 'allowed',
        'GET /api/v1/autocomplete/customers' => 'allowed',
        'GET /api/v1/autocomplete/employees' => 'allowed',
        'GET /api/v1/autocomplete/products' => 'allowed',
        'GET /api/v1/autocomplete/suppliers' => 'allowed',
        'GET /api/v1/autocomplete/vehicles' => 'allowed',
        'GET /api/v1/autocomplete/workorders' => 'allowed',
        'GET /api/v1/automation/status' => 'blocked',
        'POST /api/v1/backup' => 'blocked',
        'GET /api/v1/backup/history' => 'blocked',
        'GET /api/v1/bookings' => 'allowed',
        'GET /api/v1/car-hotel' => 'allowed',
        'GET /api/v1/car-hotel/{id}' => 'allowed',
        'GET /api/v1/carpass/activities' => 'allowed',
        'GET /api/v1/carpass/observations/{id}' => 'allowed',
        'GET /api/v1/carpass/settings' => 'blocked',
        'GET /api/v1/carpass/standard-terms' => 'allowed',
        'GET /api/v1/carpass/status/{guid}' => 'blocked',
        'GET /api/v1/carpass/vhr/{guid}' => 'blocked',
        'GET /api/v1/carpass/workorder-status/{id}' => 'allowed',
        'GET /api/v1/cashbook' => 'allowed',
        'GET /api/v1/cashbook/{id}' => 'allowed',
        'GET /api/v1/coda/export' => 'blocked',
        'GET /api/v1/coda/files' => 'allowed',
        'GET /api/v1/coda/files/{id}' => 'allowed',
        'GET /api/v1/coda/files/{id}/download' => 'blocked',
        'GET /api/v1/coda/settings' => 'blocked',
        'GET /api/v1/coda/statements/{id}/transactions' => 'allowed',
        'GET /api/v1/coda/stats' => 'allowed',
        'GET /api/v1/coda/transactions' => 'allowed',
        'GET /api/v1/coda/transactions/unreconciled' => 'allowed',
        'GET /api/v1/contracts' => 'allowed',
        'GET /api/v1/contracts/search' => 'allowed',
        'GET /api/v1/contracts/{id}' => 'allowed',
        'GET /api/v1/cross-reference/customer/{id}' => 'allowed',
        'GET /api/v1/cross-reference/dashboard' => 'allowed',
        'GET /api/v1/cross-reference/invoice/{id}' => 'allowed',
        'GET /api/v1/cross-reference/planning/{id}' => 'allowed',
        'GET /api/v1/cross-reference/search' => 'allowed',
        'GET /api/v1/cross-reference/vehicle/{id}' => 'allowed',
        'GET /api/v1/cross-reference/workorder/{id}' => 'allowed',
        'GET /api/v1/customers' => 'allowed',
        'GET /api/v1/customers/search' => 'allowed',
        'GET /api/v1/customers/{id}' => 'allowed',
        'GET /api/v1/customers/{id}/gdpr-export' => 'blocked',
        'GET /api/v1/div/settings' => 'blocked',
        'GET /api/v1/email/status' => 'blocked',
        'GET /api/v1/employees' => 'allowed',
        'GET /api/v1/employees/search' => 'allowed',
        'GET /api/v1/employees/{id}' => 'allowed',
        'GET /api/v1/fleet' => 'allowed',
        'GET /api/v1/fleet/{id}' => 'allowed',
        'GET /api/v1/garage-register' => 'allowed',
        'GET /api/v1/garage-register/export' => 'blocked',
        'GET /api/v1/garage-register/{id}' => 'allowed',
        'GET /api/v1/garage-register/{id}/audit' => 'allowed',
        'GET /api/v1/google/auth' => 'blocked',
        'GET /api/v1/google/callback' => 'blocked',
        'GET /api/v1/google/status' => 'blocked',
        'GET /api/v1/health' => 'allowed',
        'GET /api/v1/health/ping' => 'allowed',
        'GET /api/v1/import/backup-files' => 'blocked',
        'GET /api/v1/import/incoming' => 'blocked',
        'GET /api/v1/invoice-lines' => 'allowed',
        'GET /api/v1/invoices' => 'allowed',
        'GET /api/v1/invoices/archive-export' => 'blocked',
        'GET /api/v1/invoices/search' => 'allowed',
        'GET /api/v1/invoices/{id}' => 'allowed',
        'GET /api/v1/invoices/{id}/legal' => 'allowed',
        'GET /api/v1/invoices/{id}/pdf' => 'allowed',
        'GET /api/v1/invoices/{id}/peppol-lookup' => 'blocked',
        'GET /api/v1/jobs/failed' => 'blocked',
        'GET /api/v1/jobs/stats' => 'blocked',
        'GET /api/v1/migrations/status' => 'blocked',
        'GET /api/v1/notifications/history/{type}/{id}' => 'blocked',
        'GET /api/v1/notifications/log' => 'blocked',
        'GET /api/v1/orders' => 'allowed',
        'GET /api/v1/orders/{id}' => 'allowed',
        'GET /api/v1/orders/{id}/items' => 'allowed',
        'GET /api/v1/orders/{id}/status-history' => 'allowed',
        'GET /api/v1/peppol/incoming' => 'blocked',
        'GET /api/v1/peppol/incoming/{id}' => 'blocked',
        'GET /api/v1/peppol/log/{id}' => 'blocked',
        'GET /api/v1/peppol/lookup' => 'blocked',
        'GET /api/v1/peppol/settings' => 'blocked',
        'GET /api/v1/peppol/status/{id}' => 'allowed',
        'GET /api/v1/peppol/ubl/{id}' => 'allowed',
        'GET /api/v1/planning' => 'allowed',
        'GET /api/v1/planning/{id}' => 'allowed',
        'GET /api/v1/portal-admin/accounts' => 'blocked',
        'GET /api/v1/portal-admin/log' => 'blocked',
        'GET /api/v1/portal-admin/signatures/{invoiceId}' => 'blocked',
        'GET /api/v1/portal/dashboard' => 'allowed',
        'GET /api/v1/portal/invoices' => 'allowed',
        'GET /api/v1/portal/invoices/{id}' => 'allowed',
        'GET /api/v1/portal/profile' => 'allowed',
        'GET /api/v1/portal/quotes' => 'allowed',
        'GET /api/v1/portal/quotes/{id}' => 'allowed',
        'GET /api/v1/public/booking/slots' => 'allowed',
        'GET /api/v1/public/payment/{token}' => 'allowed',
        'POST /api/v1/public/payment' => 'allowed',
        'GET /api/v1/replacement-vehicles' => 'allowed',
        'GET /api/v1/replacement-vehicles/{id}' => 'allowed',
        'GET /api/v1/reports/dashboard' => 'allowed',
        'GET /api/v1/reports/e-reporting' => 'blocked',
        'GET /api/v1/reports/monthly' => 'allowed',
        'GET /api/v1/search' => 'allowed',
        'GET /api/v1/search/quick' => 'allowed',
        'GET /api/v1/sepay/settings' => 'blocked',
        'GET /api/v1/sepay/status/{ref}' => 'blocked',
        'GET /api/v1/sepay/transactions' => 'blocked',
        'GET /api/v1/settings' => 'allowed',
        'GET /api/v1/status-registry' => 'allowed',
        'GET /api/v1/statuses' => 'allowed',
        'GET /api/v1/statuses/buttons/{workorder_id}' => 'allowed',
        'GET /api/v1/statuses/pipeline' => 'allowed',
        'GET /api/v1/statuses/transitions/{from_status}' => 'allowed',
        'GET /api/v1/statuses/{status_code}' => 'allowed',
        'GET /api/v1/stock' => 'allowed',
        'GET /api/v1/stock/search' => 'allowed',
        'GET /api/v1/stock/{id}' => 'allowed',
        'GET /api/v1/suppliers' => 'allowed',
        'GET /api/v1/suppliers/categories' => 'allowed',
        'GET /api/v1/suppliers/search' => 'allowed',
        'GET /api/v1/suppliers/{id}' => 'allowed',
        'GET /api/v1/suppliers/{id}/contacts' => 'allowed',
        'GET /api/v1/suppliers/{id}/credentials' => 'blocked',
        'GET /api/v1/time-entries' => 'allowed',
        'GET /api/v1/time-entries/{id}' => 'allowed',
        'GET /api/v1/users' => 'allowed',
        'GET /api/v1/users/{id}' => 'allowed',
        'GET /api/v1/vehicles' => 'allowed',
        'GET /api/v1/vehicles/search' => 'allowed',
        'GET /api/v1/vehicles/{id}' => 'allowed',
        'GET /api/v1/workorder-costs/summary' => 'allowed',
        'GET /api/v1/workorder-costs/{id}' => 'allowed',
        'GET /api/v1/workorder-lines' => 'allowed',
        'GET /api/v1/workorder-revisions' => 'allowed',
        'GET /api/v1/workorder-revisions/by-workorder/{workorder_id}' => 'allowed',
        'GET /api/v1/workorder-revisions/{id}' => 'allowed',
        'GET /api/v1/workorders' => 'allowed',
        'GET /api/v1/workorders/search' => 'allowed',
        'GET /api/v1/workorders/{id}' => 'allowed',
        'GET /api/v1/workorders/{id}/available-statuses' => 'allowed',
        'GET /api/v1/workorders/{id}/closure-checklist' => 'allowed',
        'GET /api/v1/workorders/{id}/inspection/photos/{filename}' => 'allowed',
        'GET /api/v1/workorders/{id}/payment-link' => 'blocked',
        'GET /api/v1/workorders/{id}/status-history' => 'allowed',
        'PATCH /api/v1/customers/{id}' => 'allowed',
        'PATCH /api/v1/employees/{id}' => 'allowed',
        'PATCH /api/v1/garage-register/{id}/lock' => 'allowed',
        'PATCH /api/v1/orders/{id}/status' => 'allowed',
        'PATCH /api/v1/portal-admin/invoices/{id}/visibility' => 'blocked',
        'PATCH /api/v1/stock/{id}' => 'allowed',
        'PATCH /api/v1/time-entries/{id}' => 'allowed',
        'PATCH /api/v1/vehicles/{id}' => 'allowed',
        'PATCH /api/v1/workorders/{id}' => 'allowed',
        'PATCH /api/v1/workorders/{id}/status' => 'allowed',
        'POST /api/v1/app-notifications/cleanup' => 'blocked',
        'POST /api/v1/app-notifications/generate' => 'allowed',
        'POST /api/v1/app-notifications/read-all' => 'allowed',
        'POST /api/v1/app-notifications/{id}/read' => 'allowed',
        'POST /api/v1/auth/2fa/disable' => 'blocked',
        'POST /api/v1/auth/2fa/enable' => 'blocked',
        'POST /api/v1/auth/2fa/setup' => 'blocked',
        'POST /api/v1/auth/2fa/verify' => 'allowed',
        'POST /api/v1/auth/change-password' => 'blocked',
        'POST /api/v1/auth/login' => 'allowed',
        'POST /api/v1/auth/logout' => 'allowed',
        'POST /api/v1/auth/refresh' => 'allowed',
        'POST /api/v1/auth/register' => 'blocked',
        'POST /api/v1/automation/backup' => 'blocked',
        'POST /api/v1/automation/cleanup' => 'blocked',
        'POST /api/v1/automation/contract-expiry' => 'blocked',
        'POST /api/v1/automation/keuring-reminders' => 'blocked',
        'POST /api/v1/automation/low-stock' => 'blocked',
        'POST /api/v1/automation/overdue-invoices' => 'blocked',
        'POST /api/v1/automation/run' => 'blocked',
        'POST /api/v1/car-hotel' => 'allowed',
        'POST /api/v1/carpass/confirm/{guid}' => 'blocked',
        'POST /api/v1/carpass/correction/{guid}' => 'blocked',
        'POST /api/v1/carpass/description/{guid}' => 'blocked',
        'POST /api/v1/carpass/queue/{id}' => 'blocked',
        'POST /api/v1/carpass/retry/{id}' => 'blocked',
        'POST /api/v1/carpass/submit/{id}' => 'blocked',
        'POST /api/v1/carpass/test' => 'blocked',
        'POST /api/v1/cashbook' => 'allowed',
        'POST /api/v1/coda/import' => 'allowed',
        'POST /api/v1/coda/statements/{id}/reconcile' => 'allowed',
        'POST /api/v1/coda/statements/{id}/unreconcile' => 'allowed',
        'POST /api/v1/coda/transactions/{id}/match' => 'allowed',
        'POST /api/v1/coda/transactions/{id}/unmatch' => 'allowed',
        'POST /api/v1/contracts' => 'allowed',
        'POST /api/v1/customers' => 'allowed',
        'POST /api/v1/customers/{id}/gdpr-erase' => 'blocked',
        'POST /api/v1/div/test' => 'blocked',
        'POST /api/v1/email/send' => 'blocked',
        'POST /api/v1/employees' => 'allowed',
        'POST /api/v1/fleet' => 'allowed',
        'POST /api/v1/garage-register' => 'allowed',
        'POST /api/v1/garage-register/{id}/correction' => 'allowed',
        'POST /api/v1/google/import' => 'blocked',
        'POST /api/v1/google/sync' => 'blocked',
        'POST /api/v1/google/sync/{id}' => 'blocked',
        'POST /api/v1/import/batch-parse' => 'blocked',
        'POST /api/v1/import/legacy-incoming' => 'blocked',
        'POST /api/v1/import/legacy-invoices' => 'blocked',
        'POST /api/v1/import/parse-file' => 'blocked',
        'POST /api/v1/import/upload' => 'blocked',
        'POST /api/v1/invoice-lines' => 'allowed',
        'POST /api/v1/invoices' => 'allowed',
        'POST /api/v1/invoices/from-workorder/{wo_id}' => 'allowed',
        'POST /api/v1/invoices/{id}/credit-note' => 'allowed',
        'POST /api/v1/invoices/{id}/reverse-payment' => 'allowed',
        'POST /api/v1/invoices/{id}/payment-link' => 'blocked',
        'POST /api/v1/invoices/{id}/send' => 'blocked',
        'POST /api/v1/jobs/retry/{id}' => 'blocked',
        'POST /api/v1/jobs/work' => 'blocked',
        'POST /api/v1/jobs/work/{queue}' => 'blocked',
        'POST /api/v1/migrations/mark-all' => 'blocked',
        'POST /api/v1/migrations/run' => 'blocked',
        'POST /api/v1/notifications/process-reminders' => 'blocked',
        'POST /api/v1/notifications/werkorder-status' => 'blocked',
        'POST /api/v1/orders' => 'allowed',
        'POST /api/v1/orders/from-workorder/{id}' => 'allowed',
        'POST /api/v1/orders/{id}/items' => 'allowed',
        'POST /api/v1/orders/{id}/receive' => 'allowed',
        'POST /api/v1/peppol/incoming' => 'blocked',
        'POST /api/v1/peppol/queue/{id}' => 'blocked',
        'POST /api/v1/peppol/retry/{id}' => 'blocked',
        'POST /api/v1/peppol/send/{id}' => 'blocked',
        'POST /api/v1/peppol/test' => 'blocked',
        'POST /api/v1/peppol/validate/{id}' => 'allowed',
        'POST /api/v1/planning' => 'allowed',
        'POST /api/v1/portal-admin/invite' => 'blocked',
        'POST /api/v1/portal-admin/request-signature/{invoiceId}' => 'blocked',
        'POST /api/v1/portal/auth/activate' => 'allowed',
        'POST /api/v1/portal/auth/forgot-password' => 'blocked',
        'POST /api/v1/portal/auth/login' => 'allowed',
        'POST /api/v1/portal/auth/reset-password' => 'allowed',
        'POST /api/v1/portal/change-password' => 'allowed',
        'POST /api/v1/portal/quotes/{id}/sign' => 'allowed',
        'POST /api/v1/public/booking' => 'allowed',
        'POST /api/v1/replacement-vehicles' => 'allowed',
        'POST /api/v1/restore' => 'blocked',
        'POST /api/v1/sepay/cancel/{ref}' => 'blocked',
        'POST /api/v1/sepay/generate-keys' => 'blocked',
        'POST /api/v1/sepay/pay' => 'blocked',
        'POST /api/v1/sepay/test' => 'blocked',
        'POST /api/v1/statuses/cache/clear' => 'blocked',
        'POST /api/v1/stock' => 'allowed',
        'POST /api/v1/suppliers' => 'allowed',
        'POST /api/v1/suppliers/{id}/contacts' => 'allowed',
        'POST /api/v1/time-entries' => 'allowed',
        'POST /api/v1/users' => 'blocked',
        'POST /api/v1/users/{id}/2fa/reset' => 'blocked',
        'POST /api/v1/vehicles' => 'allowed',
        'POST /api/v1/webhooks/supplier/{supplierId}' => 'blocked',
        'POST /api/v1/workorder-costs/sync-all' => 'allowed',
        'POST /api/v1/workorder-costs/{id}/sync-time' => 'allowed',
        'POST /api/v1/workorder-lines' => 'allowed',
        'POST /api/v1/workorder-lines/{id}/from-stock' => 'allowed',
        'POST /api/v1/workorder-revisions' => 'allowed',
        'POST /api/v1/workorder-revisions/{id}/approve' => 'allowed',
        'POST /api/v1/workorder-revisions/{id}/reject' => 'allowed',
        'POST /api/v1/workorders' => 'allowed',
        'POST /api/v1/workorders/{id}/change-status' => 'allowed',
        'POST /api/v1/workorders/{id}/deliver' => 'allowed',
        'POST /api/v1/workorders/{id}/inspection' => 'allowed',
        'POST /api/v1/workorders/{id}/notify-ready' => 'blocked',
        'PUT /api/v1/bookings/{id}' => 'allowed',
        'PUT /api/v1/car-hotel/{id}' => 'allowed',
        'PUT /api/v1/carpass/settings' => 'blocked',
        'PUT /api/v1/cashbook/{id}' => 'allowed',
        'PUT /api/v1/coda/settings' => 'blocked',
        'PUT /api/v1/contracts/{id}' => 'allowed',
        'PUT /api/v1/customers/{id}' => 'allowed',
        'PUT /api/v1/div/settings' => 'blocked',
        'PUT /api/v1/employees/{id}' => 'allowed',
        'PUT /api/v1/fleet/{id}' => 'allowed',
        'PUT /api/v1/garage-register/{id}' => 'allowed',
        'PUT /api/v1/invoice-lines/{id}' => 'allowed',
        'PUT /api/v1/invoices/{id}' => 'allowed',
        'PUT /api/v1/orders/{id}' => 'allowed',
        'PUT /api/v1/orders/{id}/items/{itemId}' => 'allowed',
        'PUT /api/v1/peppol/settings' => 'blocked',
        'PUT /api/v1/planning/{id}' => 'allowed',
        'PUT /api/v1/replacement-vehicles/{id}' => 'allowed',
        'PUT /api/v1/sepay/settings' => 'blocked',
        'PUT /api/v1/settings' => 'allowed',
        'PUT /api/v1/stock/{id}' => 'allowed',
        'PUT /api/v1/suppliers/{id}' => 'allowed',
        'PUT /api/v1/suppliers/{id}/credentials' => 'blocked',
        'PUT /api/v1/time-entries/{id}' => 'allowed',
        'PUT /api/v1/users/{id}' => 'blocked',
        'PUT /api/v1/vehicles/{id}' => 'allowed',
        'PUT /api/v1/workorder-lines/{id}' => 'allowed',
        'PUT /api/v1/workorder-revisions/{id}' => 'allowed',
        'PUT /api/v1/workorders/{id}' => 'allowed',
    ];

    /** @return string[] alle "METHOD /template" uit routes/*.php */
    private function routesFromFiles(): array
    {
        $routes = [];
        foreach (glob(dirname(__DIR__, 2) . '/routes/*.php') ?: [] as $file) {
            $src = (string) file_get_contents($file);
            preg_match_all(
                "/\\\$router->(get|post|put|patch|delete)\\('([^']+)'/",
                $src,
                $matches,
                PREG_SET_ORDER
            );
            foreach ($matches as $match) {
                $routes[] = strtoupper($match[1]) . ' ' . $match[2];
            }
        }
        sort($routes);
        return array_values(array_unique($routes));
    }

    public function testEveryRouteIsClassifiedForDemo(): void
    {
        $routes = $this->routesFromFiles();
        $classified = array_keys(self::MATRIX);
        sort($classified);
        self::assertSame(
            $classified,
            $routes,
            'Nieuwe/verwijderde route: classificeer ze in DemoMode + deze matrix'
        );
    }

    public function testDemoMatrixDecisions(): void
    {
        foreach (self::MATRIX as $route => $expected) {
            [$method, $template] = explode(' ', $route, 2);
            $reason = DemoMode::blockedReason($method, $template);
            if ($expected === 'allowed') {
                self::assertNull($reason, "$route moet in demo mogen");
            } else {
                self::assertNotNull($reason, "$route moet in demo geblokkeerd zijn");
            }
        }
    }

    public function testDemoBypassAttemptsStayBlocked(): void
    {
        $b = DemoMode::blockedReason(...);
        // Router cast 1abc naar int 1: template-match moet dit vangen.
        self::assertNotNull($b('POST', '/api/v1/invoices/1abc/send'));
        self::assertNotNull($b('PUT', '/api/v1/suppliers/1abc/credentials'));
        self::assertNotNull($b('POST', '/api/v1/workorders/1abc/notify-ready'));
        self::assertNotNull($b('GET', '/api/v1/suppliers/1abc/credentials'));
        // Voorheen ongedekt (NULL in de oude guard).
        foreach (
            [
            ['POST', '/api/v1/auth/register'],
            ['POST', '/api/v1/automation/run'],
            ['POST', '/api/v1/automation/cleanup'],
            ['POST', '/api/v1/jobs/work'],
            ['DELETE', '/api/v1/jobs/purge'],
            ['POST', '/api/v1/customers/1/gdpr-erase'],
            ['GET', '/api/v1/customers/1/gdpr-export'],
            ['POST', '/api/v1/peppol/send/1'],
            ['POST', '/api/v1/carpass/submit/1'],
            ['POST', '/api/v1/sepay/pay'],
            ['POST', '/api/v1/import/upload'],
            ['DELETE', '/api/v1/customers/1'],
            ['GET', '/api/v1/google/auth'],
            ['POST', '/api/v1/google/sync'],
            ['POST', '/api/v1/invoices/1/payment-link'],
            ['DELETE', '/api/v1/portal-admin/accounts/1'],
            ['GET', '/api/v1/backup/history'],
            ['GET', '/api/v1/peppol/settings'],
            ['PUT', '/api/v1/carpass/settings'],
            ['POST', '/api/v1/webhooks/supplier/1'],
            ['POST', '/api/v1/totally/new-mutation'],
            ] as [$method, $path]
        ) {
            self::assertNotNull($b($method, $path), "$method $path moet geblokkeerd zijn");
        }
        // Settings: alleen met veilige velden.
        self::assertNotNull($b('PUT', '/api/v1/settings', ['iban']));
        self::assertNull($b('PUT', '/api/v1/settings', ['company_name']));
        // Normale demo-flow blijft speelbaar.
        self::assertNull($b('POST', '/api/v1/workorders'));
        self::assertNull($b('POST', '/api/v1/auth/login'));
        self::assertNull($b('GET', '/api/v1/customers'));
    }

    public function testServiceLevelDemoGuardsExist(): void
    {
        $root = dirname(__DIR__, 2);
        foreach (
            [
            'src/Services/PeppolService.php',
            'src/Services/CarPassService.php',
            'src/Services/SepayService.php',
            'src/Services/GoogleCalendarService.php',
            'src/Services/DivService.php',
            'src/Services/EmailService.php',
            'src/Controllers/ImportController.php',
            ] as $file
        ) {
            $src = (string) file_get_contents($root . '/' . $file);
            self::assertStringContainsString('DemoMode::', $src, $file);
        }
        $entrypoint = (string) file_get_contents($root . '/docker-entrypoint.sh');
        self::assertStringContainsString('DEMO_MODE: cron uitgeschakeld', $entrypoint);
        self::assertStringContainsString('DEMO_*', $entrypoint);
        $router = (string) file_get_contents($root . '/src/Core/Router.php');
        self::assertStringContainsString("blockedReason(", $router);
        self::assertStringContainsString('$route[' . "'path']", $router);
    }

    public function testCfConnectingIpOnlyInCloudflareMode(): void
    {
        $r = SecurityHelper::resolveClientIp(...);
        $trusted = ['172.16.0.0/12'];
        // Achter Tailscale/docker-proxy (trusted, geen Cloudflare):
        // client-gespoofde CF-header wordt genegeerd, XFF wint.
        self::assertSame(
            '203.0.113.9',
            $r('172.18.0.5', '203.0.113.9', '198.51.100.77', $trusted)
        );
        self::assertSame(
            '172.18.0.5',
            $r('172.18.0.5', null, '198.51.100.77', $trusted)
        );
        // Expliciete Cloudflare-modus: CF-header telt wel.
        self::assertSame(
            '198.51.100.77',
            $r('172.18.0.5', '203.0.113.9', '198.51.100.77', $trusted, true)
        );
        // Ook in CF-modus: onvertrouwde peer kan niets spoofen.
        self::assertSame(
            '203.0.113.9',
            $r('203.0.113.9', null, '198.51.100.77', $trusted, true)
        );
        // Kapotte CF-waarde in CF-modus valt terug op XFF.
        self::assertSame(
            '203.0.113.9',
            $r('172.18.0.5', '203.0.113.9', 'geen-ip', $trusted, true)
        );
        $demo = (string) file_get_contents(dirname(__DIR__, 2) . '/docker-compose.demo.yml');
        self::assertStringContainsString('TRUST_CLOUDFLARE: "false"', $demo);
        self::assertStringNotContainsString('192.168.0.0/16', $demo);
    }
}
