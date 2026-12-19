<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Hardcore frontend batch 1: HTML-injectie via rauwe id-interpolatie
 * in data-args en value-attributen, destructieve acties op hover/
 * focus/input, demo/disabled-afdwinging in de delegatie en de
 * origin-guard op apiFetchRaw (Bearer alleen naar eigen origin).
 */
class HardcoreFrontendBatch1Test extends TestCase
{
    private function src(string $rel): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $rel);
    }

    /** @return string[] */
    private function frontendJs(): array
    {
        $root = dirname(__DIR__, 2) . '/frontend';
        $files = [];
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($it as $file) {
            $path = $file->getPathname();
            if (
                $file->isFile() && str_ends_with($path, '.js')
                && !str_contains($path, '/vendor/')
            ) {
                $files[] = $path;
            }
        }
        sort($files);
        return $files;
    }

    public function testNoRawInterpolationInDataArgsOrValue(): void
    {
        $violations = [];
        foreach ($this->frontendJs() as $path) {
            $lines = file($path) ?: [];
            foreach ($lines as $i => $line) {
                if (!preg_match('/data-args-\w+\s*=|value\s*=\s*["\']/', $line)) {
                    continue;
                }
                // Alleen het attribuut-deel bekijken, niet de rest van de regel.
                if (
                    preg_match_all(
                        '/(?:data-args-\w+|value)\s*=\s*(\'[^\']*\'|"[^"]*")/',
                        $line,
                        $attrs
                    )
                ) {
                    foreach ($attrs[1] as $attr) {
                        if (preg_match_all('/\$\{([^}]*)\}/', $attr, $exprs)) {
                            foreach ($exprs[1] as $expr) {
                                $e = trim($expr);
                                $safe = str_starts_with($e, 'Number(')
                                    || str_starts_with($e, 'esc(')
                                    || str_starts_with($e, 'escHtml(')
                                    || $e === 'args'
                                    || $e === 'isVrij?1:0';
                                if (!$safe) {
                                    $violations[] = basename($path) . ':' . ($i + 1)
                                        . ' ${' . $e . '}';
                                }
                            }
                        }
                    }
                }
            }
        }
        self::assertSame(
            [],
            $violations,
            'Rauwe interpolatie in data-args en value (gebruik Number(id)||0 '
            . 'of esc(JSON.stringify(...))): ' . implode('; ', $violations)
        );
    }

    public function testDestructiveActionsOnlyOnClickSubmitChange(): void
    {
        $actions = $this->src('frontend/js/actions.js');
        self::assertStringContainsString('SAFE_ACTIONS_BY_EVENT', $actions);
        self::assertStringContainsString(
            "const DESTRUCTIVE_EVENTS = new Set(['click', 'submit', 'change'])",
            $actions
        );
        // Hover/focus/input-lijsten bevatten geen destructieve acties.
        foreach (
            ['doLogout', 'deletePlanItem', 'gdprAnonimiseerKlant',
                  'revokePaymentLink', 'saveKlant'] as $name
        ) {
            $pos = strpos($actions, 'SAFE_ACTIONS_BY_EVENT');
            $end = strpos($actions, 'DESTRUCTIVE_EVENTS');
            self::assertStringNotContainsString(
                "'{$name}'",
                substr($actions, (int) $pos, (int) $end - (int) $pos)
            );
        }
    }

    public function testDisabledAndDemoEnforcedCentrally(): void
    {
        $actions = $this->src('frontend/js/actions.js');
        self::assertStringContainsString('isDisabledEl(el)', $actions);
        self::assertStringContainsString("aria-disabled", $actions);
        self::assertStringContainsString(
            'isDemoMode() && DEMO_DISABLED_ACTIONS.has(name)',
            $actions
        );
        $ui = $this->src('frontend/js/ui.js');
        self::assertStringContainsString('DEMO_DISABLED_ACTIONS } from', $ui);
        self::assertStringContainsString('if (isDemoMode()) applyDemoMode();', $ui);
    }

    public function testApiFetchRawOriginGuard(): void
    {
        $api = $this->src('frontend/js/api.js');
        self::assertStringContainsString('isSameOriginUrl', $api);
        self::assertStringContainsString("delete headers['Authorization']", $api);
        self::assertStringContainsString("credentials: 'omit'", $api);
        // Externe foto-URL wordt geweigerd, niet opgehaald.
        $wo = $this->src('frontend/js/modules/werkorders.js');
        self::assertStringContainsString('Externe foto-URL', $wo);
    }
}
