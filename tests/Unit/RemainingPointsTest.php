<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Services\BelgianInvoice;
use GaragePro\Services\EReportingService;
use GaragePro\Services\OnlineBookingService;
use GaragePro\Services\PaymentLinkService;
use GaragePro\Services\Peppol\SmpLookupService;
use GaragePro\Services\Peppol\StorecoveAccessPoint;
use GaragePro\Services\TotpService;
use GaragePro\Services\TwoFactorService;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Resterende punten (v41): 2FA TOTP, Peppol SMP-lookup, Storecove
 * raw UBL, anonieme betaallink, online boeken, e-reporting export.
 * DB-logica tegen in-memory SQLite; netwerk via geïnjecteerde fakes.
 */
class RemainingPointsTest extends TestCase
{
    private function db(): PDO
    {
        // Pdo\Sqlite (PHP 8.4+) i.p.v. de in 8.5 deprecated
        // PDO::sqliteCreateFunction().
        $db = class_exists(\Pdo\Sqlite::class)
            ? new \Pdo\Sqlite('sqlite::memory:')
            : new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        if ($db instanceof \Pdo\Sqlite) {
            $db->createFunction('NOW', static fn(): string => date('Y-m-d H:i:s'));
        } else {
            $db->sqliteCreateFunction('NOW', static fn(): string => date('Y-m-d H:i:s'));
        }
        $db->exec(
            'CREATE TABLE user_two_factor (
                user_id INTEGER PRIMARY KEY, secret_encrypted TEXT,
                pending_secret_encrypted TEXT, enabled_at TEXT,
                last_used_counter INTEGER, created_at TEXT, updated_at TEXT)'
        );
        $db->exec(
            'CREATE TABLE two_factor_recovery_codes (
                id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER,
                code_hash TEXT, used_at TEXT, created_at TEXT)'
        );
        $db->exec(
            'CREATE TABLE two_factor_challenges (
                id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER,
                token_hash TEXT, expires_at TEXT, attempts INTEGER DEFAULT 0,
                used_at TEXT, created_at TEXT)'
        );
        $db->exec(
            'CREATE TABLE security_audit_log (
                id INTEGER PRIMARY KEY AUTOINCREMENT, actor_user_id INTEGER,
                target_user_id INTEGER, action TEXT, details_json TEXT,
                ip_address TEXT, created_at TEXT)'
        );
        $db->exec(
            'CREATE TABLE users (
                id INTEGER PRIMARY KEY, token_version INTEGER NOT NULL DEFAULT 0)'
        );
        $db->exec("INSERT INTO users (id, token_version) VALUES (1, 0), (2, 0)");
        $db->exec(
            'CREATE TABLE refresh_tokens (
                id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER,
                family_id TEXT, token_hash TEXT, revoked_at TEXT,
                expires_at TEXT, created_at TEXT, last_used_at TEXT,
                user_agent TEXT, ip_address TEXT)'
        );
        $db->exec(
            'CREATE TABLE peppol_smp_cache (
                participant_id TEXT PRIMARY KEY, registered INTEGER,
                smp_url TEXT, checked_at TEXT, expires_at TEXT)'
        );
        $db->exec(
            'CREATE TABLE invoice_payment_links (
                id INTEGER PRIMARY KEY AUTOINCREMENT, invoice_id INTEGER,
                token_hash TEXT, expires_at TEXT, revoked_at TEXT,
                created_by INTEGER, last_accessed_at TEXT, created_at TEXT)'
        );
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

    private function scalar(PDO $db, string $sql): mixed
    {
        $stmt = $db->query($sql);
        self::assertNotFalse($stmt);
        return $stmt->fetchColumn();
    }

    /** @return array<int, mixed> */
    private function column(PDO $db, string $sql): array
    {
        $stmt = $db->query($sql);
        self::assertNotFalse($stmt);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    // ── TOTP ─────────────────────────────────────────────────────────

    public function testTotpRfc6238Vectors(): void
    {
        // RFC 6238 testsecret "12345678901234567890" (ASCII), SHA-1.
        $secret = TotpService::base32Encode('12345678901234567890');
        self::assertSame('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', $secret);
        // T=59 → 94287082 (8 cijfers) → 6 cijfers: 287082.
        self::assertSame('287082', TotpService::codeAt($secret, 59));
        // T=1111111109 → 07081804 → 081804.
        self::assertSame('081804', TotpService::codeAt($secret, 1111111109));
        self::assertSame(1, TotpService::verify($secret, '287082', 59));
        self::assertNull(TotpService::verify($secret, '000000', 59));
        self::assertNull(TotpService::verify($secret, '28708', 59));
        self::assertNull(TotpService::verify('!!!', '287082', 59));
    }

    public function testTotpSecretAndOtpauthUrl(): void
    {
        $secret = TotpService::generateSecret();
        self::assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $secret);
        $url = TotpService::otpauthUrl('GaragePro', 'admin@garagepro.local', $secret);
        self::assertStringStartsWith('otpauth://totp/GaragePro:admin%40garagepro.local?', $url);
        self::assertStringContainsString('secret=' . $secret, $url);
        self::assertStringContainsString('issuer=GaragePro', $url);
    }

    public function testRecoveryCodeFormatAndHash(): void
    {
        $codes = TotpService::generateRecoveryCodes();
        self::assertCount(10, $codes);
        self::assertSame($codes, array_unique($codes));
        foreach ($codes as $code) {
            self::assertTrue(TotpService::isRecoveryCodeFormat($code));
            self::assertTrue(TotpService::isRecoveryCodeFormat(strtolower(str_replace('-', '', $code))));
        }
        self::assertFalse(TotpService::isRecoveryCodeFormat('te-kort'));
        self::assertSame(
            TotpService::hashRecoveryCode($codes[0]),
            TotpService::hashRecoveryCode(strtolower($codes[0]))
        );
    }

    // ── 2FA service ──────────────────────────────────────────────────

    /** @return array{0: TwoFactorService, 1: string, 2: string[]} */
    private function enabledTwoFactor(PDO $db, int $userId = 1): array
    {
        $service = new TwoFactorService($db);
        $setup = $service->setup($userId, 'admin@garagepro.local');
        self::assertSame('ok', $setup['status']);
        $code = TotpService::codeAt((string) $setup['secret']);
        $enable = $service->enable($userId, (string) $code);
        self::assertSame('ok', $enable['status']);
        return [$service, (string) $setup['secret'], $enable['recovery_codes']];
    }

    public function testTwoFactorSetupEnableFlow(): void
    {
        $db = $this->db();
        $service = new TwoFactorService($db);
        self::assertSame(
            ['enabled' => false, 'recovery_codes_remaining' => 0, 'pending' => false],
            $service->status(1)
        );
        // Enable zonder setup → no_pending.
        self::assertSame('no_pending', $service->enable(1, '123456')['status']);

        $setup = $service->setup(1, 'admin@garagepro.local');
        self::assertSame('ok', $setup['status']);
        self::assertFalse($service->isEnabled(1));
        // Secret staat versleuteld in de DB, niet plaintext.
        $stored = (string) $this->scalar($db, 'SELECT pending_secret_encrypted FROM user_two_factor');
        self::assertStringStartsWith('enc:v1:', $stored);
        self::assertStringNotContainsString((string) $setup['secret'], $stored);

        // Foute code → invalid_code, blijft pending.
        $wrong = TotpService::codeAt((string) $setup['secret']) === '000000' ? '111111' : '000000';
        self::assertSame('invalid_code', $service->enable(1, $wrong)['status']);
        self::assertFalse($service->isEnabled(1));

        $code = (string) TotpService::codeAt((string) $setup['secret']);
        $enable = $service->enable(1, $code);
        self::assertSame('ok', $enable['status']);
        self::assertCount(10, $enable['recovery_codes']);
        self::assertTrue($service->isEnabled(1));
        self::assertSame(10, $service->status(1)['recovery_codes_remaining']);
        // Recovery codes alleen als hash in de DB.
        $hashes = $this->column($db, 'SELECT code_hash FROM two_factor_recovery_codes');
        foreach ($enable['recovery_codes'] as $plain) {
            self::assertNotContains($plain, $hashes);
            self::assertContains(TotpService::hashRecoveryCode($plain), $hashes);
        }
        // Opnieuw setup/enable terwijl actief → already_enabled.
        self::assertSame('already_enabled', $service->setup(1, 'a@b.local')['status']);
        self::assertSame('already_enabled', $service->enable(1, $code)['status']);
    }

    public function testTwoFactorChallengeTotpAndReplay(): void
    {
        $db = $this->db();
        [$service, $secret] = $this->enabledTwoFactor($db);
        // Enable verbruikte de huidige counter: dezelfde code opnieuw
        // als login-code = replay en moet falen.
        $challenge = $service->createChallenge(1);
        $sameCode = (string) TotpService::codeAt($secret);
        self::assertSame('invalid', $service->verifyChallenge($challenge, $sameCode)['status']);
        // Volgende periode werkt wel (simuleer door last_used_counter
        // terug te zetten alsof de tijd verstreken is).
        $db->exec('UPDATE user_two_factor SET last_used_counter = last_used_counter - 2');
        $result = $service->verifyChallenge($challenge, $sameCode);
        self::assertSame('ok', $result['status']);
        self::assertSame(1, $result['user_id']);
        // Challenge is éénmalig.
        self::assertSame('invalid', $service->verifyChallenge($challenge, $sameCode)['status']);
        self::assertSame('invalid', $service->verifyChallenge('onbekend-token', $sameCode)['status']);
    }

    public function testTwoFactorChallengeRecoveryCodeSingleUse(): void
    {
        $db = $this->db();
        [$service, , $recovery] = $this->enabledTwoFactor($db);
        $challenge = $service->createChallenge(1);
        self::assertSame('ok', $service->verifyChallenge($challenge, $recovery[0])['status']);
        self::assertSame(9, $service->status(1)['recovery_codes_remaining']);
        // Hergebruik van dezelfde recovery code faalt.
        $challenge2 = $service->createChallenge(1);
        self::assertSame('invalid', $service->verifyChallenge($challenge2, $recovery[0])['status']);
        // Nieuwe challenge trekt de vorige open challenge in.
        $challenge3 = $service->createChallenge(1);
        self::assertSame('invalid', $service->verifyChallenge($challenge2, $recovery[1])['status']);
        self::assertSame('ok', $service->verifyChallenge($challenge3, $recovery[1])['status']);
    }

    public function testTwoFactorChallengeExpiryAndAttempts(): void
    {
        $db = $this->db();
        [$service] = $this->enabledTwoFactor($db);
        $challenge = $service->createChallenge(1);
        $db->exec("UPDATE two_factor_challenges SET expires_at = '2000-01-01 00:00:00'");
        self::assertSame('expired', $service->verifyChallenge($challenge, '123456')['status']);

        $challenge = $service->createChallenge(1);
        for ($i = 1; $i < TwoFactorService::CHALLENGE_MAX_ATTEMPTS; $i++) {
            self::assertSame('invalid', $service->verifyChallenge($challenge, 'XXXX-XXXX-XXXX')['status']);
        }
        self::assertSame(
            'too_many_attempts',
            $service->verifyChallenge($challenge, 'XXXX-XXXX-XXXX')['status']
        );
        // Daarna is de challenge dood, ook met een goede code.
        self::assertSame('invalid', $service->verifyChallenge($challenge, '123456')['status']);
    }

    public function testTwoFactorDisableAndAdminResetAudit(): void
    {
        $db = $this->db();
        [$service, , $recovery] = $this->enabledTwoFactor($db);
        self::assertSame('invalid_code', $service->disable(1, 'XXXX-XXXX-XXXX')['status']);
        self::assertTrue($service->isEnabled(1));
        self::assertSame('ok', $service->disable(1, $recovery[0])['status']);
        self::assertFalse($service->isEnabled(1));
        self::assertSame('not_enabled', $service->disable(1, $recovery[1])['status']);

        [$service] = $this->enabledTwoFactor($db, 2);
        $service->adminReset(1, 2, '127.0.0.1');
        self::assertFalse($service->isEnabled(2));
        $actions = $this->column($db, 'SELECT action FROM security_audit_log ORDER BY id');
        self::assertContains('two_factor_enabled', $actions);
        self::assertContains('two_factor_disabled', $actions);
        self::assertContains('two_factor_admin_reset', $actions);
        $resetStmt = $db->query(
            "SELECT actor_user_id, target_user_id FROM security_audit_log
             WHERE action = 'two_factor_admin_reset'"
        );
        self::assertNotFalse($resetStmt);
        $reset = $resetStmt->fetch(PDO::FETCH_ASSOC);
        self::assertIsArray($reset);
        self::assertSame(1, (int) $reset['actor_user_id']);
        self::assertSame(2, (int) $reset['target_user_id']);
    }

    // ── Peppol SMP-lookup ────────────────────────────────────────────

    public function testSmpDnsNameHashing(): void
    {
        // OpenPeppol-voorbeeld: 9915:test → bekende base32-hash.
        $name = SmpLookupService::smlDnsName('9915:test');
        self::assertSame(
            'eh5boavaktmbgzyh2a63dz4qov33fvp5nsdvqklucfraayoodw6a'
            . '.iso6523-actorid-upis.participant.sml.prod.tech.peppol.org',
            $name
        );
    }

    public function testSmpLookupRegisteredViaNaptrAndServiceGroup(): void
    {
        $db = $this->db();
        $seenUrl = null;
        $service = new SmpLookupService(
            $db,
            static fn(string $name): array => [[
                'service' => 'Meta:SMP',
                'regexp' => '!.*!https://smp.example.be/!',
            ]],
            static function (string $url) use (&$seenUrl): array {
                $seenUrl = $url;
                return ['status' => 200, 'body' => '<ServiceGroup/>'];
            }
        );
        $result = $service->lookup('BE0123.456.749');
        self::assertTrue($result['format_valid']);
        self::assertTrue($result['registered']);
        self::assertSame('smp', $result['source']);
        self::assertSame('0208', $result['endpoint_scheme']);
        self::assertSame(
            'https://smp.example.be/iso6523-actorid-upis%3A%3A0208%3A0123456749',
            $seenUrl
        );
        // Tweede lookup komt uit de cache (DNS zou nu falen).
        $cachedService = new SmpLookupService(
            $db,
            static fn(string $name): bool => false,
            static fn(string $url): array => ['status' => 0, 'body' => '']
        );
        $cached = $cachedService->lookup('BE0123456749');
        self::assertTrue($cached['registered']);
        self::assertSame('cache', $cached['source']);
    }

    public function testSmpNaptrPhpDnsRecordKeys(): void
    {
        // Echte vorm van PHP dns_get_record(DNS_NAPTR).
        $url = SmpLookupService::smpUrlFromNaptr([[
            'host' => 'x.iso6523-actorid-upis.participant.sml.prod.tech.peppol.org',
            'class' => 'IN',
            'ttl' => 60,
            'type' => 'NAPTR',
            'order' => 100,
            'pref' => 10,
            'flags' => 'U',
            'services' => 'Meta:SMP',
            'regex' => '!.*!https://smp.peppol.storecove.com!',
            'replacement' => '',
        ]]);
        self::assertSame('https://smp.peppol.storecove.com', $url);
    }

    public function testSmpLookupNotRegisteredAndFallbacks(): void
    {
        // Geen NAPTR-record → niet geregistreerd.
        $service = new SmpLookupService(
            $this->db(),
            static fn(string $name): array => [],
            static fn(string $url): array => ['status' => 200, 'body' => '']
        );
        $result = $service->lookup('BE0123456749');
        self::assertFalse($result['registered']);
        self::assertSame('smp', $result['source']);

        // Resolverfout (offline) → eerlijk onbekend.
        $service = new SmpLookupService(
            $this->db(),
            static fn(string $name): bool => false,
            static fn(string $url): array => ['status' => 200, 'body' => '']
        );
        $result = $service->lookup('BE0123456749');
        self::assertNull($result['registered']);
        self::assertSame('unknown', $result['source']);

        // SMP 404 → niet geregistreerd; SMP 500/timeout → onbekend.
        $naptr = static fn(string $name): array => [[
            'service' => 'Meta:SMP', 'regexp' => '!.*!https://smp.example.be/!',
        ]];
        $service = new SmpLookupService(
            $this->db(),
            $naptr,
            static fn(string $url): array => ['status' => 404, 'body' => '']
        );
        self::assertFalse($service->lookup('BE0123456749')['registered']);
        $service = new SmpLookupService(
            $this->db(),
            $naptr,
            static fn(string $url): array => ['status' => 0, 'body' => '']
        );
        $result = $service->lookup('BE0123456749');
        self::assertNull($result['registered']);
        self::assertSame('unknown', $result['source']);

        // Ongeldig btw-nummer → geen lookup, format_check.
        $result = $service->lookup('BE0123456700');
        self::assertFalse($result['format_valid']);
        self::assertNull($result['registered']);
        self::assertSame('format_check', $result['source']);
    }

    // ── Storecove raw UBL ────────────────────────────────────────────

    public function testStorecoveRawUblPayload(): void
    {
        $ubl = '<?xml version="1.0"?><Invoice><ID>F-2026-0001</ID></Invoice>';
        $captured = null;
        $adapter = new StorecoveAccessPoint(
            ['api_key' => 'test-key', 'sender_id' => 42, 'sandbox' => 1],
            static function (string $method, string $url, ?array $body) use (&$captured): array {
                $captured = [$method, $url, $body];
                return ['status' => 201, 'body' => ['guid' => 'guid-123']];
            }
        );
        $result = $adapter->sendUbl($ubl, [
            'invoice_number' => 'F-2026-0001',
            'document_type' => 'invoice',
            'receiver_enterprise_number' => '0123456749',
        ]);
        self::assertTrue($result['success']);
        self::assertSame('guid-123', $result['document_id'] ?? null);
        [$method, $url, $body] = $captured;
        self::assertSame('POST', $method);
        self::assertSame(
            'https://api-sandbox.storecove.com/api/v2/document_submissions',
            $url
        );
        self::assertSame(42, $body['legalEntityId']);
        self::assertSame(
            [['scheme' => 'BE:EN', 'id' => '0123456749']],
            $body['routing']['eIdentifiers']
        );
        self::assertSame('invoice', $body['document']['documentType']);
        // Ruwe UBL, base64 — geen JSON-factuur meer.
        self::assertSame(
            $ubl,
            base64_decode($body['document']['rawDocumentData']['document'], true)
        );
        self::assertArrayNotHasKey('invoice', $body['document']);
        // Log-payload bevat geen XML-inhoud.
        self::assertStringNotContainsString(
            base64_encode($ubl),
            (string) json_encode($result['payload'] ?? [])
        );
        // Idempotency-guid is stabiel voor dezelfde UBL.
        $again = $adapter->buildPayload($ubl, ['receiver_enterprise_number' => '0123456749']);
        self::assertSame($body['idempotencyGuid'], $again['idempotencyGuid']);
    }

    public function testStorecoveErrorsAndStatusMapping(): void
    {
        $adapter = new StorecoveAccessPoint(
            ['api_key' => '', 'sender_id' => 0],
            static fn(string $m, string $u, ?array $b): array => ['status' => 200, 'body' => []]
        );
        self::assertFalse($adapter->sendUbl('<Invoice/>', [
            'receiver_enterprise_number' => '0123456749',
        ])['success']);

        $adapter = new StorecoveAccessPoint(
            ['api_key' => 'k', 'sender_id' => 1],
            static fn(string $m, string $u, ?array $b): array =>
                ['status' => 422, 'body' => ['errors' => ['ongeldige UBL']]]
        );
        $result = $adapter->sendUbl('<Invoice/>', ['receiver_enterprise_number' => '0123456749']);
        self::assertFalse($result['success']);
        self::assertStringContainsString('ongeldige UBL', (string) ($result['error'] ?? ''));
        // Zonder ontvanger-identifier wordt er niets verstuurd.
        self::assertFalse($adapter->sendUbl('<Invoice/>', [])['success']);

        self::assertSame('delivered', StorecoveAccessPoint::mapStatus('delivered'));
        self::assertSame('failed', StorecoveAccessPoint::mapStatus('rejected'));
        self::assertSame('queued', StorecoveAccessPoint::mapStatus('iets-anders'));
    }

    // ── Betaallink ───────────────────────────────────────────────────

    public function testPaymentLinkLifecycle(): void
    {
        $db = $this->db();
        $service = new PaymentLinkService($db);
        $link = $service->create(7, 1);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $link['token']);
        self::assertSame(7, $service->resolve($link['token']));
        // Alleen de hash in de DB.
        $stored = (string) $this->scalar($db, 'SELECT token_hash FROM invoice_payment_links');
        self::assertSame(hash('sha256', $link['token']), $stored);
        // Onbekend/rommel-token → null.
        self::assertNull($service->resolve(str_repeat('a', 64)));
        self::assertNull($service->resolve('niet-een-token'));
        // Nieuwe link trekt de oude in.
        $link2 = $service->create(7, 1);
        self::assertNull($service->resolve($link['token']));
        self::assertSame(7, $service->resolve($link2['token']));
        // Expiry.
        $db->exec("UPDATE invoice_payment_links SET expires_at = '2000-01-01 00:00:00'");
        self::assertNull($service->resolve($link2['token']));
        // Revoke.
        $link3 = $service->create(7, 1);
        self::assertSame(1, $service->revoke(7));
        self::assertNull($service->resolve($link3['token']));
    }

    public function testPaymentLinkPublicPayloadHasNoCustomerPii(): void
    {
        $invoice = [
            'id' => 101,
            'invoice_number' => 'F-2026-0101',
            'total' => 227.0,
            'payment_status' => 'open',
            'due_date' => '2027-01-17',
            'structured_reference' => BelgianInvoice::structuredReference(101),
            'customer_name' => 'Geheim BV',
            'customer_vat' => 'BE0123456749',
        ];
        $company = [
            'company_name' => 'Garage Demo BV',
            'iban' => 'BE68539007547034',
            'bic' => 'BBRUBEBB',
        ];
        $payload = PaymentLinkService::publicPayload($invoice, $company);
        self::assertSame(
            ['invoice_number', 'amount_due', 'currency', 'structured_communication',
             'epc_payload', 'status', 'due_date', 'company_name'],
            array_keys($payload)
        );
        self::assertSame(227.0, $payload['amount_due']);
        self::assertSame('EUR', $payload['currency']);
        self::assertStringContainsString('EUR227.00', (string) $payload['epc_payload']);
        self::assertStringNotContainsString('Geheim', (string) json_encode($payload));
        // Betaald → niets meer te betalen, geen EPC.
        $invoice['payment_status'] = 'betaald';
        $paid = PaymentLinkService::publicPayload($invoice, $company);
        self::assertSame(0.0, $paid['amount_due']);
        self::assertNull($paid['epc_payload']);
    }

    // ── Online boeken ────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private function bookingData(string $date, string $start = '09:00', string $email = 'klant@voorbeeld.example'): array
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

    private function futureWeekday(): string
    {
        $date = new \DateTimeImmutable('+7 days');
        while ((int) $date->format('N') === 7) {
            $date = $date->modify('+1 day');
        }
        return $date->format('Y-m-d');
    }

    public function testBookingValidationAndHoneypot(): void
    {
        $date = $this->futureWeekday();
        self::assertSame([], OnlineBookingService::validate($this->bookingData($date)));
        $spam = $this->bookingData($date);
        $spam['website'] = 'http://spam.example';
        self::assertNotEmpty(OnlineBookingService::validate($spam));
        $bad = $this->bookingData('2020-01-06');
        $bad['email'] = 'geen-email';
        $bad['name'] = '';
        $errors = OnlineBookingService::validate($bad);
        self::assertGreaterThanOrEqual(3, count($errors));
        // Zondag gesloten.
        $sunday = new \DateTimeImmutable('next sunday');
        self::assertNotEmpty(
            OnlineBookingService::validate($this->bookingData($sunday->format('Y-m-d')))
        );
    }

    public function testBookingSlotsRespectPlanningAndCapacity(): void
    {
        $db = $this->db();
        $service = new OnlineBookingService($db);
        $settings = OnlineBookingService::settings(['booking_capacity_per_slot' => 2]);
        $date = $this->futureWeekday();
        $slots = OnlineBookingService::slotsForDate($date, $settings, $service->occupancy($date, $settings));
        self::assertCount(9, $slots); // 08:00–17:00, uur-slots
        self::assertTrue($slots[1]['available']);
        self::assertSame('09:00', $slots[1]['start']);

        // Planning bezet 09:00–11:00 met 2 items → 09:00 en 10:00 vol.
        $db->exec(
            "INSERT INTO planning_items (date, start_time, end_time, status) VALUES
             ('{$date}', '09:00', '11:00', 'gepland'),
             ('{$date}', '08:30', '10:30', 'bezig'),
             ('{$date}', '09:00', '10:00', 'geannuleerd')"
        );
        $slots = OnlineBookingService::slotsForDate($date, $settings, $service->occupancy($date, $settings));
        $byStart = array_column($slots, null, 'start');
        self::assertFalse($byStart['09:00']['available']);
        self::assertFalse($byStart['10:00']['available']);
        self::assertTrue($byStart['11:00']['available']);
        // Zondag: geen slots.
        $sunday = (new \DateTimeImmutable('next sunday'))->format('Y-m-d');
        self::assertSame([], OnlineBookingService::slotsForDate($sunday, $settings, []));
    }

    public function testBookingCreateCapacityDuplicateAndFull(): void
    {
        $db = $this->db();
        $service = new OnlineBookingService($db);
        $settings = OnlineBookingService::settings(['booking_capacity_per_slot' => 2]);
        $date = $this->futureWeekday();

        $first = $service->create($this->bookingData($date), $settings, '127.0.0.1');
        self::assertSame('ok', $first['status']);
        self::assertSame('10:00', $first['end']);
        // Zelfde e-mail + slot → duplicate.
        self::assertSame(
            'duplicate',
            $service->create($this->bookingData($date), $settings)['status']
        );
        // Tweede plaats vullen, derde boeking → vol.
        self::assertSame('ok', $service->create(
            $this->bookingData($date, '09:00', 'twee@voorbeeld.example'),
            $settings
        )['status']);
        self::assertSame('full', $service->create(
            $this->bookingData($date, '09:00', 'drie@voorbeeld.example'),
            $settings
        )['status']);
        // Ongeldig slot (buiten openingsuren / geen slotgrens).
        self::assertSame('invalid_slot', $service->create(
            $this->bookingData($date, '09:30', 'vier@voorbeeld.example'),
            $settings
        )['status']);
        self::assertSame('invalid_slot', $service->create(
            $this->bookingData($date, '18:00', 'vier@voorbeeld.example'),
            $settings
        )['status']);
        // Geweigerde boeking maakt de plaats weer vrij.
        $db->exec("UPDATE online_bookings SET status = 'rejected' WHERE email = 'twee@voorbeeld.example'");
        self::assertSame('ok', $service->create(
            $this->bookingData($date, '09:00', 'drie@voorbeeld.example'),
            $settings
        )['status']);
        $status = $this->scalar($db, 'SELECT status FROM online_bookings ORDER BY id LIMIT 1');
        self::assertSame('pending', $status);
    }

    // ── E-reporting ──────────────────────────────────────────────────

    public function testEReportingRowCsvAndTotals(): void
    {
        $invoice = [
            'id' => 101,
            'invoice_number' => 'F-2026-0101',
            'type' => 'factuur',
            'issue_date' => '2026-12-18',
            'service_date' => '2026-12-17',
            'due_date' => '2027-01-17',
            'customer_vat' => 'BE0987654394',
            'customer_peppol_id' => null,
            'subtotal' => 200.0,
            'vat_amount' => 27.0,
            'total' => 227.0,
            'vat_regime' => 'standaard',
            'structured_reference' => BelgianInvoice::structuredReference(101),
            'payment_status' => 'verstuurd',
            'peppol_status' => 'sent',
            'peppol_document_id' => 'guid-1',
            'original_invoice_number' => null,
            'archive_hash' => 'abc',
        ];
        $lines = [
            ['description' => 'Werk', 'quantity' => 1, 'unit_price' => 100.0, 'vat_percentage' => 21],
            ['description' => 'Band', 'quantity' => 2, 'unit_price' => 50.0, 'vat_percentage' => 6],
        ];
        $company = ['vat_number' => 'BE0123456749', 'kbo_number' => '0123456749'];
        $row = EReportingService::row($invoice, $lines, $company);
        self::assertSame('0123456749', $row['supplier_enterprise_number']);
        self::assertSame('0987654394', $row['customer_enterprise_number']);
        self::assertCount(2, $row['vat_breakdown']);
        self::assertSame(227.0, $row['total_incl_vat']);

        $credit = $row;
        $credit['type'] = 'creditnota';
        $credit['invoice_number'] = 'F-2026-0102';
        $totals = EReportingService::totals([$row, $credit]);
        self::assertSame(2, $totals['count']);
        self::assertSame(0.0, $totals['total_incl_vat']);

        $csv = EReportingService::toCsv([$row]);
        self::assertStringContainsString('invoice_number;type;issue_date', $csv);
        self::assertStringContainsString('"F-2026-0101"', $csv);
    }

    // ── Routes / contracten ──────────────────────────────────────────

    public function testRemainingPointsRoutesExist(): void
    {
        $root = dirname(__DIR__, 2);
        $routes = '';
        foreach (glob($root . '/routes/*.php') ?: [] as $file) {
            $routes .= (string) file_get_contents($file);
        }
        foreach (
            [
            '/api/v1/auth/2fa/setup',
            '/api/v1/auth/2fa/enable',
            '/api/v1/auth/2fa/disable',
            '/api/v1/auth/2fa/status',
            '/api/v1/auth/2fa/verify',
            '/api/v1/users/{id}/2fa/reset',
            '/api/v1/invoices/{id}/peppol-lookup',
            '/api/v1/invoices/{id}/payment-link',
            '/api/v1/public/payment/{token}',
            '/api/v1/public/booking/slots',
            '/api/v1/public/booking',
            '/api/v1/bookings',
            '/api/v1/bookings/{id}',
            '/api/v1/reports/e-reporting',
            ] as $route
        ) {
            self::assertStringContainsString($route, $routes, "Route ontbreekt: {$route}");
        }
        $router = (string) file_get_contents($root . '/src/Core/Router.php');
        self::assertStringContainsString("'/api/v1/auth/2fa/verify'", $router);
        self::assertStringContainsString("'/api/v1/public/'", $router);
        self::assertFileExists($root . '/database/migration_v41_remaining_points.sql');
    }
}
