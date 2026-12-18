<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Statische levering van de frontend: compressie en caching.
 *
 * Regressies die dit bewaakt:
 * - Apache serveert .js als text/javascript; stond alleen
 *   application/javascript in de deflate-lijst, dan ging alle JS
 *   (incl. 205 KB Chart.js) ongecomprimeerd over de lijn.
 * - Cache-Control: no-store dwong bij elk bezoek een volledige
 *   herdownload af; no-cache revalideert via ETag (304) en is dus
 *   even vers maar vrijwel gratis.
 * - js/vendor/ heeft de versie in de bestandsnaam en mag daarom
 *   immutable lang gecachet worden.
 */
class StaticAssetDeliveryTest extends TestCase
{
    private function conf(): string
    {
        return (string) file_get_contents(
            dirname(__DIR__, 2) . '/docker/000-default.conf'
        );
    }

    public function testJavascriptIsCompressed(): void
    {
        $conf = $this->conf();
        self::assertMatchesRegularExpression(
            '/AddOutputFilterByType DEFLATE[^\\n]*\\btext\\/javascript\\b/',
            $conf,
            'text/javascript ontbreekt in de deflate-lijst: JS gaat ongecomprimeerd'
        );
        self::assertMatchesRegularExpression(
            '/AddOutputFilterByType DEFLATE[^\\n]*\\btext\\/css\\b/',
            $conf
        );
        self::assertMatchesRegularExpression(
            '/AddOutputFilterByType DEFLATE[^\\n]*\\bapplication\\/json\\b/',
            $conf
        );
    }

    public function testAppAssetsRevalidateAndVendorIsImmutable(): void
    {
        $conf = $this->conf();
        self::assertStringNotContainsString('Cache-Control "no-store', $conf);
        self::assertStringContainsString(
            'Header set Cache-Control "no-cache"',
            $conf
        );
        // Anders matcht If-None-Match nooit op de "-gzip"-ETag en
        // revalideert elke asset als 200 + volledige body.
        self::assertStringContainsString('DeflateAlterETag NoChange', $conf);
        self::assertMatchesRegularExpression(
            '/<Directory \\/var\\/www\\/html\\/frontend\\/js\\/vendor>\\s*'
            . 'Header set Cache-Control "public, max-age=31536000, immutable"/',
            $conf
        );
        // Immutable is alleen veilig met een versie in de bestandsnaam.
        $vendor = glob(dirname(__DIR__, 2) . '/frontend/js/vendor/*.js') ?: [];
        self::assertNotEmpty($vendor);
        foreach ($vendor as $file) {
            self::assertMatchesRegularExpression(
                '/-\\d+\\.\\d+\\.\\d+\\./',
                basename($file),
                basename($file) . ' mist een versie in de naam voor immutable caching'
            );
        }
    }
}
