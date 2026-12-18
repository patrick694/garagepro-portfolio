<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * CSP: geen inline event handlers en geen inline style-attributen meer,
 * dus script-src én style-src zonder 'unsafe-inline'. Inline styles zijn
 * vervangen door utility classes (.u1, .u2, ...) in
 * frontend/css/garagepro.css; element.style-toewijzingen in JS (CSSOM)
 * vallen niet onder style-src en blijven werken.
 */
class CspInlineHandlersTest extends TestCase
{
    private function src(string $rel): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $rel);
    }

    public function testNoInlineEventHandlers(): void
    {
        $base = dirname(__DIR__, 2) . '/frontend';
        $files = [$base . '/index.html', $base . '/portaal/index.html',
            $base . '/portaal/portaal.js'];
        foreach (glob($base . '/js/*.js') ?: [] as $f) {
            $files[] = $f;
        }
        foreach (glob($base . '/js/modules/*.js') ?: [] as $f) {
            $files[] = $f;
        }
        foreach ($files as $file) {
            $code = (string) file_get_contents($file);
            self::assertDoesNotMatchRegularExpression(
                '/\bon(click|change|submit|input|focus|blur|mouseover|mouseout|mousedown)="/',
                $code,
                basename($file) . ' bevat nog een inline handler; gebruik data-action-*'
            );
            self::assertStringNotContainsString('<script>', $code, basename($file));
        }
    }

    public function testCspScriptSrcWithoutUnsafeInline(): void
    {
        $conf = $this->src('docker/000-default.conf');
        // Alleen eigen scripts: geen unsafe-inline, geen externe CDN.
        self::assertMatchesRegularExpression("/script-src 'self';/", $conf);
        self::assertStringNotContainsString("script-src 'self' 'unsafe-inline'", $conf);
        self::assertStringNotContainsString('cdn.jsdelivr.net', $conf);
        // Tailwind Play CDN is vervangen door lokaal gegenereerde CSS.
        self::assertStringNotContainsString('cdn.tailwindcss.com', $conf);
    }

    public function testChartJsVendoredLocallyWithSri(): void
    {
        // Chart.js wordt lazy geladen door het dashboard (niet
        // render-blocking in index.html, dus het loginscherm wacht
        // niet op 205 KB) en de versie zit in de bestandsnaam zodat
        // de immutable cache-header veilig is.
        $html = $this->src('frontend/index.html');
        self::assertStringNotContainsString('cdn.jsdelivr.net', $html);
        self::assertStringNotContainsString('vendor/chart', $html);
        $dashboard = $this->src('frontend/js/modules/dashboard.js');
        self::assertStringContainsString('js/vendor/chart-4.4.4.umd.min.js', $dashboard);
        self::assertSame(1, preg_match("/integrity = '(sha384-[^']+)'/", $dashboard, $m));
        $file = dirname(__DIR__, 2) . '/frontend/js/vendor/chart-4.4.4.umd.min.js';
        self::assertFileExists($file);
        // SRI in de loader moet exact bij het gevendorte bestand horen.
        $actual = 'sha384-' . base64_encode((string) hash_file('sha384', $file, true));
        self::assertSame($actual, $m[1] ?? '');
        // Licentie-header van Chart.js blijft behouden.
        $head = substr((string) file_get_contents($file), 0, 300);
        self::assertStringContainsString('Chart.js v4.4.4', $head);
        self::assertStringContainsString('Released under the MIT License', $head);
    }

    public function testPortalUsesLocalTailwindCss(): void
    {
        $html = $this->src('frontend/portaal/index.html');
        self::assertStringNotContainsString('cdn.tailwindcss.com', $html);
        self::assertStringNotContainsString('portaal-config.js', $html);
        self::assertStringContainsString('href="portaal.css"', $html);
        // Gegenereerde CSS bevat de klassen die de loginpagina gebruikt.
        $css = $this->src('frontend/portaal/portaal.css');
        foreach (['.bg-gray-50', '.bg-blue-600', '.min-h-screen', '.rounded-2xl', '.shadow-xl'] as $cls) {
            self::assertStringContainsString($cls, $css, $cls);
        }
        self::assertFileDoesNotExist(dirname(__DIR__, 2) . '/frontend/portaal/portaal-config.js');
    }

    public function testNoInlineStyleAttributes(): void
    {
        $base = dirname(__DIR__, 2) . '/frontend';
        $files = [$base . '/index.html', $base . '/portaal/index.html',
            $base . '/portaal/portaal.js'];
        foreach (glob($base . '/js/*.js') ?: [] as $f) {
            $files[] = $f;
        }
        foreach (glob($base . '/js/modules/*.js') ?: [] as $f) {
            $files[] = $f;
        }
        foreach ($files as $file) {
            $code = (string) file_get_contents($file);
            // style="..." in HTML/JS-templates wordt door style-src
            // geblokkeerd zodra 'unsafe-inline' weg is; gebruik een
            // utility class uit css/garagepro.css.
            self::assertDoesNotMatchRegularExpression(
                '/\bstyle="/',
                $code,
                basename($file) . ' bevat nog een inline style-attribuut; gebruik een utility class'
            );
            self::assertStringNotContainsString(
                '<style',
                $code,
                basename($file) . ' bevat een <style>-element; dat blokkeert style-src'
            );
            // setAttribute('style', ...) wordt net als een attribuut
            // geblokkeerd; element.style (CSSOM) mag wel.
            self::assertDoesNotMatchRegularExpression(
                "/setAttribute\\(\\s*['\"]style['\"]/",
                $code,
                basename($file) . ' zet style via setAttribute; gebruik element.style of een class'
            );
        }
    }

    public function testCspStyleSrcWithoutUnsafeInline(): void
    {
        $conf = $this->src('docker/000-default.conf');
        self::assertMatchesRegularExpression("/style-src 'self';/", $conf);
        self::assertStringNotContainsString("style-src 'self' 'unsafe-inline'", $conf);
        $helper = $this->src('src/Utils/SecurityHelper.php');
        self::assertStringNotContainsString("style-src 'self' 'unsafe-inline'", $helper);
    }

    public function testDelegationWired(): void
    {
        $actions = $this->src('frontend/js/actions.js');
        self::assertStringContainsString('data-action-', $actions);
        self::assertStringContainsString('registerAction', $actions);
        self::assertStringContainsString(
            "import './actions.js'",
            $this->src('frontend/js/app.js')
        );
        self::assertStringContainsString(
            'src="../js/actions.js"',
            $this->src('frontend/portaal/index.html')
        );
    }
}
