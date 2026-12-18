<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use PHPUnit\Framework\TestCase;

/** Docs-cijfers die stil verouderen: route-aantal in API.md. */
class DocsConsistencyTest extends TestCase
{
    public function testApiMdRouteCountMatchesRoutes(): void
    {
        $root = dirname(__DIR__, 2);
        $count = 0;
        foreach (glob($root . '/routes/*.php') ?: [] as $file) {
            $count += (int) preg_match_all(
                '/\$router->(get|post|put|delete|patch)\(/',
                (string) file_get_contents($file)
            );
        }
        $apiMd = (string) file_get_contents($root . '/API.md');
        self::assertStringContainsString($count . ' routes', $apiMd);
    }
}
