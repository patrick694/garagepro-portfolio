<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Core\FirstAdminCreator;
use PHPUnit\Framework\TestCase;

/**
 * GP-001: productie-installatie is seed-vrij. docker_init.sql
 * (dev/demo) houdt de fictieve demo-seed tussen
 * GP_DEMO_SEED_BEGIN/END-markers; database/prod_init.sql is daaruit
 * gegenereerd (tools/build_prod_init.py) en is wat
 * docker-compose.prod.yml mount. Deze test breekt de build als
 * demo-data naar prod_init lekt of de twee uit elkaar lopen.
 */
final class ProdInitSeedFreeTest extends TestCase
{
    private function source(string $rel): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $rel);
    }

    /**
     * Spiegel van tools/build_prod_init.py: verwijder de gemarkeerde
     * demo-blokken. De header van prod_init.sql wordt apart
     * overgeslagen in de drift-test.
     */
    private function stripDemoBlocks(string $sql): string
    {
        $kept = [];
        $skipping = false;
        $blocks = 0;
        foreach (explode("\n", $sql) as $line) {
            if (str_starts_with($line, '-- GP_DEMO_SEED_BEGIN')) {
                self::assertFalse($skipping, 'geneste GP_DEMO_SEED_BEGIN');
                $skipping = true;
                $blocks++;
                continue;
            }
            if (str_starts_with($line, '-- GP_DEMO_SEED_END')) {
                self::assertTrue($skipping, 'GP_DEMO_SEED_END zonder BEGIN');
                $skipping = false;
                continue;
            }
            if (!$skipping) {
                $kept[] = $line;
            }
        }
        self::assertFalse($skipping, 'GP_DEMO_SEED_BEGIN zonder END');
        self::assertGreaterThan(0, $blocks, 'geen demo-blokken gemarkeerd');
        return implode("\n", $kept);
    }

    public function testProdInitBevatGeenDemoData(): void
    {
        $prod = $this->source('database/prod_init.sql');
        foreach (
            [
                'admin@garagepro.local',
                'demo1234',
                'GaragePro Demo',
                'Demo Admin',
                'Voorbeeld',
                '1-ABC',
                'WVWZZZ1KZAW000101',
                'GP_DEMO_SEED',
            ] as $needle
        ) {
            self::assertStringNotContainsString($needle, $prod, $needle);
        }

        // Alleen noodzakelijke referentiedata mag geseed worden.
        preg_match_all(
            '/INSERT\s+(?:IGNORE\s+)?INTO\s+`?([a-z_]+)`?/i',
            $prod,
            $matches
        );
        // Referentie-/settings-singletons (lege defaults) mogen;
        // bedrijfsdata (klanten, voertuigen, facturen, users, ...)
        // nooit.
        $allowed = [
            'status_definitions', 'coda_settings', 'schema_migrations',
            'carpass_settings', 'peppol_settings', 'sepay_settings',
            'div_settings',
        ];
        foreach (array_unique($matches[1]) as $table) {
            self::assertContains(
                strtolower($table),
                $allowed,
                "prod_init seedt onverwachte tabel: {$table}"
            );
        }
        // Referentiedata en schema zijn er wél.
        self::assertStringContainsString('INSERT INTO `status_definitions`', $prod);
        self::assertStringContainsString('CREATE TABLE `users`', $prod);
        self::assertStringContainsString('CREATE TABLE `customers`', $prod);
        self::assertStringContainsString('must_change_password', $prod);
    }

    public function testProdInitLooptNietUitDePasMetDockerInit(): void
    {
        $expected = $this->stripDemoBlocks($this->source('database/docker_init.sql'));
        $prod = $this->source('database/prod_init.sql');
        // Sla de gegenereerde header over (tot en met de eerste
        // lege regel na het commentaarblok).
        $bodyStart = strpos($prod, "\n\n");
        self::assertNotFalse($bodyStart);
        $body = substr($prod, $bodyStart + 2);
        self::assertSame(
            rtrim($expected) . "\n",
            rtrim($body) . "\n",
            'prod_init.sql is verouderd; draai: python3 tools/build_prod_init.py'
        );
        self::assertStringContainsString('tools/build_prod_init.py', $prod);
    }

    public function testDevDemoSeedBlijftIntact(): void
    {
        $init = $this->source('database/docker_init.sql');
        self::assertStringContainsString('admin@garagepro.local', $init);
        self::assertStringContainsString('INSERT IGNORE INTO customers', $init);
        foreach (['docker-compose.yml', 'docker-compose.demo.yml'] as $compose) {
            self::assertStringContainsString(
                'database/docker_init.sql:/docker-entrypoint-initdb.d/01-init.sql',
                $this->source($compose),
                $compose
            );
        }
    }

    public function testProductieComposeMountSeedVrijeInit(): void
    {
        $compose = $this->source('docker-compose.prod.yml');
        self::assertStringContainsString(
            './database/prod_init.sql:/docker-entrypoint-initdb.d/01-init.sql:ro',
            $compose
        );
        self::assertStringNotContainsString('docker_init.sql:/docker-entrypoint', $compose);
        self::assertStringContainsString('create-admin', $compose);
    }

    public function testEersteAdminValidatie(): void
    {
        self::assertSame(
            [],
            FirstAdminCreator::validate('baas@garage.be', 'Baas', 'EenSterkWachtwoord1')
        );
        self::assertNotSame(
            [],
            FirstAdminCreator::validate('geen-email', 'Baas', 'EenSterkWachtwoord1')
        );
        self::assertNotSame(
            [],
            FirstAdminCreator::validate('baas@garage.be', '', 'EenSterkWachtwoord1')
        );
        // Te kort en het publieke demo-wachtwoord worden geweigerd.
        self::assertNotSame(
            [],
            FirstAdminCreator::validate('baas@garage.be', 'Baas', 'kort')
        );
        self::assertNotSame(
            [],
            FirstAdminCreator::validate('baas@garage.be', 'Baas', 'demo1234')
        );
        self::assertNotSame(
            [],
            FirstAdminCreator::validate('wachtwoord123@garage.be', 'Baas', 'wachtwoord123')
        );
    }

    public function testCreateAdminAlleenEersteUserMetMustChange(): void
    {
        $creator = $this->source('src/Core/FirstAdminCreator.php');
        self::assertStringContainsString('COUNT(*) AS c FROM users', $creator);
        self::assertStringContainsString('must_change_password', $creator);
        self::assertStringContainsString("\\'admin\\', 1, 1", $creator);
        $cli = $this->source('bin/create-admin.php');
        self::assertStringContainsString('FirstAdminCreator::create', $cli);
        self::assertStringContainsString('isDemoMode', $cli);
    }
}
