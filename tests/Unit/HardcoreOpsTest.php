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

    public function testDockerVolumesHardeningEnDigests(): void
    {
        foreach (['docker-compose.yml', 'docker-compose.demo.yml'] as $compose) {
            $yaml = $this->source($compose);
            foreach (
                ['uploads:/var/www/html/uploads', 'backups:/var/www/html/backups',
                      'logs:/var/www/html/logs', 'cap_drop: [ALL]',
                      'no-new-privileges:true', 'pids_limit:', 'mem_limit:',
                      'mariadb:10.11@sha256:'] as $needle
            ) {
                self::assertStringContainsString($needle, $yaml, "{$compose}: {$needle}");
            }
            self::assertStringNotContainsString('JWT_ALGORITHM', $yaml, $compose);
        }
        $demo = $this->source('docker-compose.demo.yml');
        self::assertStringContainsString('tailscale/tailscale:v1.104.7@sha256:', $demo);
        self::assertStringNotContainsString('tailscale:latest', $demo);

        $dockerfile = $this->source('Dockerfile');
        self::assertStringContainsString('php:8.4-apache@sha256:', $dockerfile);
        self::assertStringContainsString('composer:2@sha256:', $dockerfile);
        self::assertStringContainsString('a2enconf zz-garagepro-security', $dockerfile);
        $apache = $this->source('docker/apache-security.conf');
        self::assertStringContainsString('ServerTokens Prod', $apache);
        self::assertStringContainsString('TraceEnable Off', $apache);

        // Reset wist bezoekersvolumes mee, Tailscale-state blijft.
        $reset = $this->source('garagepro-demo-reset.sh');
        self::assertStringContainsString('garagepro-demo_demo_uploads', $reset);
        self::assertStringNotContainsString('volume rm garagepro-demo_demo_tailscale_state', $reset);

        $ignore = $this->source('.dockerignore');
        foreach (['e2e', 'node_modules', 'backups'] as $needle) {
            self::assertStringContainsString($needle, $ignore, $needle);
        }
    }

    public function testConfigDieNietsDoetIsWegOfWerkt(): void
    {
        $config = $this->source('src/Config/Config.php');
        // Deze env-keys worden nu echt gelezen...
        self::assertStringContainsString("'CORS_ALLOWED_ORIGINS'", $config);
        self::assertStringContainsString("'LOG_PATH'", $config);
        // ...en dode keys staan nergens meer als schijn-config.
        foreach (['.env.example', 'docker/000-default.conf'] as $rel) {
            $text = $this->source($rel);
            foreach (['JWT_ALGORITHM', 'GOOGLE_PROJECT_ID', 'MAIL_DRIVER'] as $dead) {
                self::assertStringNotContainsString($dead, $text, "{$rel}: {$dead}");
            }
        }
        self::assertStringContainsString(
            'timezone_identifiers_list()',
            $this->source('public/index.php')
        );
    }

    public function testSupplyChainGates(): void
    {
        $ci = $this->source('.github/workflows/ci.yml');
        self::assertStringContainsString('npm audit --audit-level=high', $ci);
        self::assertStringContainsString('aquasec/trivy:0.77.0@sha256:', $ci);
        self::assertStringContainsString('--ignore-unfixed --exit-code 1', $ci);
        self::assertStringContainsString('--format cyclonedx', $ci);
        self::assertStringContainsString('composer audit', $ci);

        $dependabot = $this->source('.github/dependabot.yml');
        foreach (['github-actions', 'composer', 'npm', 'docker'] as $eco) {
            self::assertStringContainsString(
                "package-ecosystem: {$eco}",
                $dependabot,
                $eco
            );
        }

        // Playwright >= 1.55.1 (GHSA-7mvr-c777-76hp fix).
        $pkg = json_decode($this->source('e2e/package.json'), true);
        $version = $pkg['devDependencies']['@playwright/test'] ?? '0';
        self::assertTrue(
            version_compare((string) $version, '1.55.1', '>='),
            "Playwright {$version} is kwetsbaar"
        );
    }
}
