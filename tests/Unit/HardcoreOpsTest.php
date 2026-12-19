<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Core\Logger;
use GaragePro\Services\Peppol\SmpLookupService;
use GaragePro\Utils\ProcessRunner;
use PHPUnit\Framework\TestCase;

/**
 * HARDCORE batch 6: quota/audit/upload/cron/webhook/payment/SMP/
 * GDPR/log-redactie/subprocess-timeout/dode config.
 */
final class HardcoreOpsTest extends TestCase
{
    private function source(string $rel): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $rel);
    }

    public function testLoggerRedactie(): void
    {
        $out = Logger::redactContext([
            'password' => 'geheim',
            'nested' => ['api_key' => 'x', 'ok' => 1],
            'iban' => 'BE00',
        ]);
        self::assertSame('***', $out['password']);
        self::assertSame('***', $out['nested']['api_key']);
        self::assertSame(1, $out['nested']['ok']);
        self::assertSame('***', $out['iban']);
    }

    public function testSmpHostNormalisatie(): void
    {
        self::assertSame(
            'https://smp.example.com/path',
            SmpLookupService::safeSmpUrl('https://SMP.Example.COM.:443/path/')
        );
        self::assertNull(SmpLookupService::safeSmpUrl('https://127.0.0.1/'));
        self::assertNull(SmpLookupService::safeSmpUrl('http://smp.example.com/'));
    }

    public function testProcessRunnerTimeout(): void
    {
        $run = ProcessRunner::run(['sleep', '5'], 1);
        self::assertTrue($run['timed_out']);
        $ok = ProcessRunner::run(['true'], 5);
        self::assertSame(0, $ok['exit']);
        self::assertFalse($ok['timed_out']);
    }

    public function testQuotaAuditEnGuardsAanwezig(): void
    {
        self::assertStringContainsString('email-send:', $this->source('src/Controllers/EmailController.php'));
        self::assertStringContainsString('manual_email', $this->source('src/Controllers/EmailController.php'));
        self::assertStringContainsString('REPLAY_REJECTED', $this->source('src/Controllers/WebhookController.php'));
        self::assertStringContainsString('HTTP_X_PAYMENT_TOKEN', $this->source('src/Controllers/PublicPaymentController.php'));
        self::assertStringContainsString(
            'time() - 300',
            $this->source('src/Services/PaymentLinkService.php')
        );
        self::assertStringContainsString('stripExif', $this->source('src/Services/WorkorderSyncService.php'));
        self::assertStringContainsString('peppol-lookup:', $this->source('src/Controllers/PeppolController.php'));
        $gdpr = $this->source('src/Services/CustomerService.php');
        foreach (['quote_signatures', 'invoice_payment_links', 'car_hotel_spots', 'contracts'] as $table) {
            self::assertStringContainsString($table, $gdpr, $table);
        }
        foreach (['cron/cron-apk-reminders.php', 'cron/process_overdue_invoices.php'] as $cron) {
            self::assertStringContainsString('flock', $this->source($cron), $cron);
        }
        $config = $this->source('src/Config/Config.php');
        self::assertStringNotContainsString('MAIL_HOST', $config);
        self::assertStringNotContainsString("config['suppliers']", $config);
    }
}
