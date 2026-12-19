<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Core\Response;
use GaragePro\Utils\SecurityHelper;
use PHPUnit\Framework\TestCase;

/**
 * Security-hardening guard: de Docker-image moet de PHP-ini echt
 * installeren (dat gebeurde niet: expose_php aan, upload_max 2M
 * terwijl de import 20 MB accepteert), headers mogen niet
 * conflicterend dubbel gezet worden en de legacy Apache-config mag
 * geen unsafe-inline of JSON-caching terugkrijgen.
 */
class SecurityHardeningTest extends TestCase
{
    private function src(string $rel): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $rel);
    }

    public function testDockerfileInstallsPhpHardeningIni(): void
    {
        $dockerfile = $this->src('Dockerfile');
        self::assertStringContainsString(
            'COPY docker/garagepro.ini /usr/local/etc/php/conf.d/garagepro.ini',
            $dockerfile
        );

        $ini = $this->src('docker/garagepro.ini');
        self::assertStringContainsString('expose_php = Off', $ini);
        self::assertStringContainsString('upload_max_filesize = 20M', $ini);
        self::assertStringContainsString('post_max_size = 105M', $ini);
        self::assertStringContainsString('open_basedir = /var/www/html/', $ini);
        // Shell-functies uit, maar proc_open moet blijven werken
        // (pdftotext, mysqldump-backup, legacy-import).
        self::assertMatchesRegularExpression(
            '/^disable_functions = .*shell_exec/m',
            $ini
        );
        self::assertDoesNotMatchRegularExpression(
            '/^disable_functions = .*proc_open/m',
            $ini
        );
    }

    public function testLegacyPhpIniMatchesDockerHardening(): void
    {
        $ini = $this->src('config/php.ini');
        self::assertStringContainsString('expose_php = Off', $ini);
        self::assertStringContainsString('upload_max_filesize = 20M', $ini);
        self::assertStringContainsString('session.cookie_secure = 1', $ini);
        self::assertDoesNotMatchRegularExpression(
            '/^disable_functions = .*proc_open/m',
            $ini
        );
    }

    public function testApacheAndPhpHeadersDoNotConflict(): void
    {
        $headers = SecurityHelper::getSecurityHeaders();
        self::assertSame('DENY', $headers['X-Frame-Options']);
        self::assertArrayNotHasKey('X-XSS-Protection', $headers);
        self::assertStringContainsString(
            "frame-ancestors 'none'",
            $headers['Content-Security-Policy']
        );
        self::assertStringNotContainsString(
            'unsafe-inline',
            $headers['Content-Security-Policy']
        );

        // Apache zet dezelfde headers voor statische bestanden; de
        // waarden moeten identiek zijn aan die van PHP.
        $conf = $this->src('docker/000-default.conf');
        self::assertStringContainsString(
            'Header always set X-Frame-Options "DENY"',
            $conf
        );
        self::assertStringContainsString(
            'Header always set Permissions-Policy "'
            . $headers['Permissions-Policy'] . '"',
            $conf
        );
        self::assertStringContainsString(
            'Header always set Strict-Transport-Security "'
            . $headers['Strict-Transport-Security'] . '"',
            $conf
        );
    }

    public function testLegacyVhostHasNoUnsafeInlineOrJsonCache(): void
    {
        $conf = $this->src('config/garagepro.conf');
        self::assertStringNotContainsString(
            "script-src 'self' 'unsafe-inline'",
            $conf
        );
        self::assertStringNotContainsString('X-XSS-Protection', $conf);
        self::assertStringContainsString('AllowOverride None', $conf);
        // Geauthenticeerde JSON mag nooit gecached worden.
        self::assertStringNotContainsString('ExpiresByType application/json', $conf);
        self::assertStringContainsString('php_value upload_max_filesize 20M', $conf);

        $htaccess = $this->src('public/.htaccess');
        self::assertStringNotContainsString('ExpiresByType application/json', $htaccess);
        self::assertStringNotContainsString('100M', $htaccess);
    }

    public function testApiResponsesAreNoStore(): void
    {
        $response = new Response();
        self::assertSame('no-store', $response->getHeaders()['Cache-Control'] ?? null);
        // CSV-download houdt zijn eigen, expliciete cache-header.
        $csv = (new Response())->csv("a;b\n");
        self::assertStringContainsString(
            'no-store',
            $csv->getHeaders()['Cache-Control'] ?? ''
        );
    }

    public function testDeadSessionCsrfHelpersRemoved(): void
    {
        // De API is stateless (JWT via Authorization-header); sessie-
        // gebaseerde CSRF-helpers werden nergens aangeroepen.
        self::assertFalse(method_exists(SecurityHelper::class, 'generateCsrfToken'));
        self::assertFalse(method_exists(SecurityHelper::class, 'validateCsrfToken'));
    }
}
