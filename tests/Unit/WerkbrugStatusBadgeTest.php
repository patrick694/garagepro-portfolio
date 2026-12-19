<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Werkbrug-badge-regressie: WO_STATUSES had geen color/cls, waardoor
 * de statusbadge in de werkbrug (lijst + banner + na statuswissel)
 * kleurloos bleef. Elke status moet nu dezelfde kleur dragen als
 * woStatusBadge elders, en de cls moet echt in de CSS bestaan met
 * exact die tekstkleur.
 */
class WerkbrugStatusBadgeTest extends TestCase
{
    private function src(string $rel): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $rel);
    }

    public function testEveryWoStatusHasColorAndCssClass(): void
    {
        $utils = $this->src('frontend/js/utils.js');
        $css = $this->src('frontend/css/garagepro.css');

        // woStatusBadge-classMap: code => cls (de canonieke statuskleuren).
        self::assertSame(1, preg_match('/const classMap = \{(.*?)\};/s', $utils, $mapMatch));
        preg_match_all("/'([A-Z_]+)': '(u\\d+)'/", $mapMatch[1] ?? '', $pairs, PREG_SET_ORDER);
        $badgeCls = [];
        foreach ($pairs as $pair) {
            $badgeCls[$pair[1]] = $pair[2];
        }

        self::assertSame(
            1,
            preg_match('/export const WO_STATUSES = \[(.*?)\];/s', $utils, $listMatch)
        );
        preg_match_all(
            "/code: '([A-Z_]+)', (?:labelKey: '[^']+', )?label: '[^']+', color: '(#[0-9a-f]{6})', cls: '(u\\d+)'/",
            $listMatch[1] ?? '',
            $entries,
            PREG_SET_ORDER
        );
        self::assertCount(8, $entries, 'elke WO-status heeft color + cls (incl. DELIVERED, GP-082)');

        foreach ($entries as [, $code, $color, $cls]) {
            self::assertSame(
                $badgeCls[$code] ?? null,
                $cls,
                "{$code}: cls wijkt af van woStatusBadge"
            );
            $pattern = '/\.' . $cls . '(?:\.' . $cls . ')*\{[^}]*color:'
                . preg_quote($color, '/') . '[; }]/';
            self::assertMatchesRegularExpression(
                $pattern,
                $css,
                "{$code}: .{$cls} in CSS heeft niet tekstkleur {$color}"
            );
        }
    }

    public function testWerkbrugBadgeUsesStatusClass(): void
    {
        $werkbrug = $this->src('frontend/js/modules/werkbrug.js');
        // Lijst- en banner-badge: layout-class + statuskleur-class.
        self::assertStringContainsString('class="u504 ${ws.cls', $werkbrug);
        self::assertStringContainsString('id="brug-status-badge" class="u505 ${ws.cls', $werkbrug);
        // Na een statuswissel wisselt de class mee (geen inline style,
        // dat zou style-src zonder unsafe-inline breken).
        self::assertStringContainsString("badge.className = 'u505 ' + (ws.cls", $werkbrug);
        self::assertStringNotContainsString('badge.style.color', $werkbrug);
    }
}
