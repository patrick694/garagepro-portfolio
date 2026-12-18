<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Config\Config;
use PHPUnit\Framework\TestCase;

/**
 * Versienummers liepen uiteen (composer 1.0.7, Config 1.0.0,
 * openapi 1.0.7, README v1.0.9). Config::VERSION is nu de enige
 * bron van waarheid; deze test faalt zodra een andere plek
 * achterblijft bij een release.
 */
class VersionConsistencyTest extends TestCase
{
    private function root(): string
    {
        return dirname(__DIR__, 2);
    }

    public function testVersionIsSemver(): void
    {
        self::assertMatchesRegularExpression(
            '/^\d+\.\d+\.\d+$/',
            Config::VERSION
        );
    }

    public function testComposerVersionMatches(): void
    {
        $composer = json_decode(
            (string) file_get_contents($this->root() . '/composer.json'),
            true
        );
        self::assertIsArray($composer);
        self::assertSame(Config::VERSION, $composer['version'] ?? null);
    }

    public function testOpenApiVersionMatches(): void
    {
        $openapi = (string) file_get_contents($this->root() . '/openapi.yaml');
        self::assertMatchesRegularExpression(
            '/^info:\n(?:.*\n)*?  version: "' . preg_quote(Config::VERSION, '/') . '"/m',
            $openapi,
            'openapi.yaml info.version wijkt af van Config::VERSION'
        );
    }

    public function testE2ePackageVersionMatches(): void
    {
        $pkg = json_decode(
            (string) file_get_contents($this->root() . '/e2e/package.json'),
            true
        );
        self::assertIsArray($pkg);
        self::assertSame(Config::VERSION, $pkg['version'] ?? null);
    }

    public function testReadmeLatestReleaseMatches(): void
    {
        $readme = (string) file_get_contents($this->root() . '/README.md');
        self::assertStringContainsString(
            'Latest release: **v' . Config::VERSION . '**',
            $readme,
            'README latest release wijkt af van Config::VERSION'
        );
    }

    public function testAppConfigExposesVersion(): void
    {
        self::assertSame(
            Config::VERSION,
            Config::getInstance()->get('app.version')
        );
    }
}
