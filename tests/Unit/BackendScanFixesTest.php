<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Core\MigrationRunner;
use GaragePro\Services\OnlineBookingService;
use GaragePro\Services\PaymentLinkService;
use GaragePro\Services\Peppol\SmpLookupService;
use PDO;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Regressietests voor de backend-scan (commit-infra ronde):
 * boekbaar verleden-slot, betaallink bij annulering/deelbetaling,
 * SMP-SSRF, ontbrekende v38-migratiemarker en de commit-tools.
 */
class BackendScanFixesTest extends TestCase
{
    private function bookingDb(): PDO
    {
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec(
            'CREATE TABLE online_bookings (
                id INTEGER PRIMARY KEY AUTOINCREMENT, booking_date TEXT,
                start_time TEXT, end_time TEXT, name TEXT, email TEXT,
                phone TEXT, license_plate TEXT, service TEXT, notes TEXT,
                status TEXT, ip_address TEXT, created_at TEXT, updated_at TEXT)'
        );
        $db->exec(
            'CREATE TABLE planning_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT, date TEXT,
                start_time TEXT, end_time TEXT, status TEXT)'
        );
        return $db;
    }

    /** @return array<string, mixed> */
    private function bookingData(string $date, string $start, string $email): array
    {
        return [
            'date' => $date,
            'start' => $start,
            'name' => 'Test Klant',
            'email' => $email,
            'phone' => '+32 470 12 34 56',
            'license_plate' => '1-ABC-123',
            'service' => 'Onderhoudsbeurt',
            'notes' => '',
            'website' => '',
        ];
    }

    public function testBookingCreateRejectsSlotInThePastToday(): void
    {
        $service = new OnlineBookingService($this->bookingDb());
        // Open vanaf 00:00: het slot van 00:00 ligt vandaag altijd in
        // het verleden (available=false) en mag niet boekbaar zijn.
        $settings = OnlineBookingService::settings([
            'booking_open_time' => '00:00',
            'booking_close_time' => '23:30',
            'booking_slot_minutes' => 30,
        ]);
        $result = $service->create(
            $this->bookingData(date('Y-m-d'), '00:00', 'klant@voorbeeld.example'),
            $settings
        );
        self::assertSame('invalid_slot', $result['status']);
    }

    public function testBookingDuplicateEmailIsCaseInsensitive(): void
    {
        $service = new OnlineBookingService($this->bookingDb());
        $settings = OnlineBookingService::settings([]);
        $date = new \DateTimeImmutable('+7 days');
        while ((int) $date->format('N') === 7) {
            $date = $date->modify('+1 day');
        }
        $day = $date->format('Y-m-d');
        self::assertSame('ok', $service->create(
            $this->bookingData($day, '09:00', 'Klant@Voorbeeld.example'),
            $settings
        )['status']);
        self::assertSame('duplicate', $service->create(
            $this->bookingData($day, '09:00', 'klant@voorbeeld.example'),
            $settings
        )['status']);
    }

    public function testPaymentPayloadCancelledAndPartiallyPaid(): void
    {
        $company = [
            'company_name' => 'Garage Demo BV',
            'iban' => 'BE68539007547034',
            'bic' => 'BBRUBEBB',
        ];
        $invoice = [
            'id' => 101,
            'invoice_number' => 'F-2026-0101',
            'total' => 227.0,
            'payment_status' => 'geannuleerd',
            'due_date' => '2027-01-17',
            'structured_reference' => '',
        ];
        // Geannuleerd (link bestond al vóór annulering): niets te betalen.
        $cancelled = PaymentLinkService::publicPayload($invoice, $company);
        self::assertSame(0.0, $cancelled['amount_due']);
        self::assertNull($cancelled['epc_payload']);

        // Deels betaald: alleen het restbedrag, ook in de EPC-QR.
        $invoice['payment_status'] = 'deels_betaald';
        $invoice['paid_amount'] = 100.0;
        $partial = PaymentLinkService::publicPayload($invoice, $company);
        self::assertSame(127.0, $partial['amount_due']);
        self::assertStringContainsString('EUR127.00', (string) $partial['epc_payload']);

        // Meer betaald dan het totaal (bv. creditnota erna): nooit negatief.
        $invoice['paid_amount'] = 300.0;
        $overpaid = PaymentLinkService::publicPayload($invoice, $company);
        self::assertSame(0.0, $overpaid['amount_due']);
        self::assertNull($overpaid['epc_payload']);
    }

    public function testSmpUrlRejectsInternalAndCredentialUrls(): void
    {
        self::assertNull(SmpLookupService::safeSmpUrl('https://169.254.169.254/latest'));
        self::assertNull(SmpLookupService::safeSmpUrl('https://192.168.1.10/smp'));
        self::assertNull(SmpLookupService::safeSmpUrl('https://10.0.0.5/smp'));
        self::assertNull(SmpLookupService::safeSmpUrl('https://[::1]/smp'));
        self::assertNull(SmpLookupService::safeSmpUrl('https://localhost/smp'));
        self::assertNull(SmpLookupService::safeSmpUrl('https://smp.local/smp'));
        self::assertNull(SmpLookupService::safeSmpUrl('https://user:pass@smp.example.com/'));
        self::assertNull(SmpLookupService::safeSmpUrl('http://smp.example.com/'));
        self::assertSame(
            'https://smp.example.com/peppol',
            SmpLookupService::safeSmpUrl('https://smp.example.com/peppol/')
        );
        // Via NAPTR: een intern adres in het record levert geen URL op.
        self::assertNull(SmpLookupService::smpUrlFromNaptr([[
            'services' => 'Meta:SMP',
            'regex' => '!.*!https://192.168.1.10/smp!',
        ]]));
    }

    public function testEveryMigrationFileHasBootstrapMarker(): void
    {
        $root = dirname(__DIR__, 2);
        $markers = (new ReflectionClass(MigrationRunner::class))
            ->getConstant('MARKERS');
        self::assertIsArray($markers);
        foreach (glob($root . '/database/migration_v*.sql') ?: [] as $file) {
            self::assertArrayHasKey(
                basename($file),
                $markers,
                basename($file) . ' mist een marker in MigrationRunner::MARKERS'
            );
        }
    }

    public function testCommitToolsExistAndValidate(): void
    {
        $root = dirname(__DIR__, 2);
        foreach (
            [
            'CONTRIBUTING.md',
            '.gitmessage',
            '.gitattributes',
            '.github/pull_request_template.md',
            'tools/check_commit_messages.py',
            'tools/generate_changelog.py',
            ] as $file
        ) {
            self::assertFileExists($root . '/' . $file);
        }
        if (!function_exists('exec')) {
            self::markTestSkipped('exec() uitgeschakeld (container-hardening)');
        }
        // De validator accepteert de conventie en weigert vrije tekst.
        $ok = tempnam(sys_get_temp_dir(), 'msg');
        $bad = tempnam(sys_get_temp_dir(), 'msg');
        self::assertIsString($ok);
        self::assertIsString($bad);
        file_put_contents($ok, "fix(backend): iets herstellen\n\nBody\n");
        file_put_contents($bad, "Een lange vrije zin zonder conventie erin\n");
        $script = escapeshellarg($root . '/tools/check_commit_messages.py');
        \exec("python3 {$script} --message-file " . escapeshellarg($ok), $out, $okCode);
        \exec("python3 {$script} --message-file " . escapeshellarg($bad), $out, $badCode);
        unlink($ok);
        unlink($bad);
        self::assertSame(0, $okCode);
        self::assertSame(1, $badCode);
    }

    public function testDockerEntrypointIsWired(): void
    {
        $root = dirname(__DIR__, 2);
        $dockerfile = (string) file_get_contents($root . '/Dockerfile');
        self::assertStringContainsString(
            'ENTRYPOINT ["/var/www/html/docker-entrypoint.sh"]',
            $dockerfile
        );
        self::assertMatchesRegularExpression('/\bcron\b/', $dockerfile);
        $entrypoint = (string) file_get_contents($root . '/docker-entrypoint.sh');
        self::assertStringContainsString('cron-jobs.sh', $entrypoint);
        self::assertStringContainsString('chmod 640 /etc/garagepro-cron.env', $entrypoint);
    }
}
