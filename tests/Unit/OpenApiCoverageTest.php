<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Elke route in routes/*.php moet in openapi.yaml gedocumenteerd zijn
 * (en omgekeerd geen verouderde operaties). Aanvullen kan met
 * `python3 tools/generate_openapi.py`.
 */
class OpenApiCoverageTest extends TestCase
{
    public function testEveryRouteIsDocumented(): void
    {
        $root = dirname(__DIR__, 2);

        $routes = [];
        foreach (glob($root . '/routes/*.php') ?: [] as $file) {
            $text = (string) file_get_contents($file);
            preg_match_all(
                "/\\\$router->(get|post|put|patch|delete)\\('([^']+)'/",
                $text,
                $matches,
                PREG_SET_ORDER
            );
            foreach ($matches as $m) {
                $routes[] = $m[1] . ' ' . str_replace('/api/v1', '', $m[2]);
            }
        }
        self::assertNotEmpty($routes);

        $documented = [];
        $current = null;
        $inPaths = false;
        foreach (explode("\n", (string) file_get_contents($root . '/openapi.yaml')) as $line) {
            if (str_starts_with($line, 'paths:')) {
                $inPaths = true;
                continue;
            }
            if (!$inPaths) {
                continue;
            }
            if (preg_match('#^  (/[^:]*):\s*$#', $line, $m) === 1) {
                $current = $m[1];
                continue;
            }
            if ($current !== null && preg_match('/^    (get|post|put|patch|delete):\s*$/', $line, $m) === 1) {
                $documented[] = $m[1] . ' ' . $current;
            }
        }

        sort($routes);
        sort($documented);
        self::assertSame(
            $routes,
            $documented,
            'openapi.yaml loopt achter op routes/ — draai tools/generate_openapi.py'
        );
    }
}
