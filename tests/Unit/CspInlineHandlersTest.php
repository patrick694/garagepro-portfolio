<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * CSP: geen inline event handlers meer, script-src zonder unsafe-inline.
 * Style-src houdt unsafe-inline zolang templates style-attributen gebruiken.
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
        self::assertMatchesRegularExpression(
            "/script-src 'self' https:\\/\\/cdn\\.jsdelivr\\.net https:\\/\\/cdn\\.tailwindcss\\.com;/",
            $conf
        );
        self::assertStringNotContainsString("script-src 'self' 'unsafe-inline'", $conf);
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
