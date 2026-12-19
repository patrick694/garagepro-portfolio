<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Hardcore frontend batch 3: backend-contracten (2FA re-auth +
 * verse tokens, supplier-maskers, betaaltoken via POST/fragment),
 * upload-limieten, download content-type, portaal/booking en
 * aangescherpte CSP/Permissions-Policy.
 */
class HardcoreFrontendBatch3Test extends TestCase
{
    private function src(string $rel): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $rel);
    }

    public function testTwoFactorReauthAndFreshTokens(): void
    {
        $tfa = $this->src('frontend/js/modules/twofactor.js');
        self::assertStringContainsString(
            "'auth/2fa/setup', 'POST', { password }",
            $tfa
        );
        self::assertStringContainsString(
            "'auth/2fa/enable', 'POST', { password, code }",
            $tfa
        );
        self::assertSame(2, substr_count($tfa, 'adoptFreshTokens(data)'));
        $auth = $this->src('frontend/js/auth.js');
        self::assertStringContainsString('export function adoptFreshTokens', $auth);
    }

    public function testSupplierCredentialsMaskedOnly(): void
    {
        $overige = $this->src('frontend/js/modules/overige.js');
        self::assertStringContainsString('_masked', $overige);
        self::assertStringContainsString('has_', $overige);
        self::assertStringContainsString("!v.startsWith('*')", $overige);
        self::assertStringContainsString("currentRole() === 'admin'", $overige);
    }

    public function testPaymentTokenPostAndFragment(): void
    {
        $payment = $this->src('frontend/js/public/payment.js');
        self::assertStringContainsString(
            'fetch(`${API}/public/payment`',
            $payment
        );
        self::assertStringContainsString(
            'body: JSON.stringify({ token })',
            $payment
        );
        self::assertStringNotContainsString('public/payment/${', $payment);
        $fact = $this->src('frontend/js/modules/facturatie.js');
        self::assertStringContainsString('#token=${encodeURIComponent(token)}', $fact);
        self::assertStringContainsString(
            'u.origin !== window.location.origin',
            $fact
        );
        self::assertStringNotContainsString('payment.html?token=', $fact);
    }

    public function testUploadLimitsAndDownloadTypes(): void
    {
        $fact = $this->src('frontend/js/modules/facturatie.js');
        self::assertStringContainsString('file.size > 2_000_000', $fact);
        $wo = $this->src('frontend/js/modules/werkorders.js');
        self::assertStringContainsString('photos.length > 10', $wo);
        self::assertStringContainsString('10 * 1024 * 1024', $wo);
        $wet = $this->src('frontend/js/modules/wetgeving.js');
        self::assertStringContainsString('DOWNLOAD_TYPES', $wet);
        self::assertStringContainsString('application/octet-stream', $wet);
    }

    public function testPortalAndBookingHardening(): void
    {
        $portal = $this->src('frontend/portaal/portaal.js');
        self::assertStringContainsString('escHtml(String(d).slice(0, 10))', $portal);
        self::assertStringContainsString(
            'noindex',
            $this->src('frontend/portaal/index.html')
        );
        $booking = $this->src('frontend/js/public/booking.js');
        self::assertStringNotContainsString("t('booking.duplicate')", $booking);
    }

    public function testHeadersTightened(): void
    {
        $conf = $this->src('docker/000-default.conf');
        foreach (
            [
                "frame-ancestors 'none'",
                "object-src 'none'",
                "worker-src 'none'",
                "base-uri 'none'",
                'payment=()',
                'usb=()',
            ] as $needle
        ) {
            self::assertStringContainsString($needle, $conf);
        }
        $helper = $this->src('src/Utils/SecurityHelper.php');
        self::assertStringContainsString("object-src 'none'", $helper);
        self::assertStringContainsString('payment=()', $helper);
    }

    public function testNoAllOneInFrontend(): void
    {
        $root = dirname(__DIR__, 2) . '/frontend';
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($it as $file) {
            $path = $file->getPathname();
            if (
                !$file->isFile() || !str_ends_with($path, '.js')
                || str_contains($path, '/vendor/')
            ) {
                continue;
            }
            self::assertStringNotContainsString(
                'all=1',
                (string) file_get_contents($path),
                $path
            );
        }
    }
}
