<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Hardcore frontend batch 2: timer-state sanitiseren + per gebruiker,
 * volledige logout-opruiming (gp:logout), idle-lock, rol-nav en
 * rol-afhankelijke collecties, portaal niet persistent.
 */
class HardcoreFrontendBatch2Test extends TestCase
{
    private function src(string $rel): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $rel);
    }

    public function testTimerStateSanitizedAndPerUser(): void
    {
        $utils = $this->src('frontend/js/utils.js');
        self::assertStringContainsString('sanitizeTimerState', $utils);
        self::assertStringContainsString('sanitizePauseLog', $utils);
        self::assertStringContainsString('timerKey', $utils);
        self::assertStringContainsString('PAUSE_TIME_RE', $utils);
        $tijd = $this->src('frontend/js/modules/tijdregistratie.js');
        self::assertStringContainsString('esc(p.from)', $tijd);
        self::assertStringContainsString('timerKey(SW_TIMER_KEY)', $tijd);
        $brug = $this->src('frontend/js/modules/werkbrug.js');
        self::assertStringContainsString('timerKey(BRUG_TIMER_KEY)', $brug);
    }

    public function testLogoutClearsEverything(): void
    {
        $auth = $this->src('frontend/js/auth.js');
        self::assertStringContainsString("CustomEvent('gp:logout')", $auth);
        self::assertStringContainsString("querySelectorAll('input, textarea')", $auth);
        self::assertStringContainsString('[id$="-subtitle"]', $auth);
        self::assertStringContainsString("startsWith('gp_timer_')", $auth);
        self::assertStringContainsString("addEventListener('pageshow'", $auth);
        self::assertStringContainsString('_gpRefreshTimer', $auth);
        foreach (
            [
            'frontend/js/modules/facturatie.js',
            'frontend/js/modules/twofactor.js',
            'frontend/js/modules/dashboard.js',
            'frontend/js/modules/tijdregistratie.js',
            'frontend/js/modules/werkbrug.js',
            ] as $rel
        ) {
            self::assertStringContainsString(
                "addEventListener('gp:logout'",
                $this->src($rel),
                $rel
            );
        }
    }

    public function testIdleLockAndRoleUi(): void
    {
        $auth = $this->src('frontend/js/auth.js');
        self::assertStringContainsString('IDLE_LOCK_MS = 20 * 60 * 1000', $auth);
        $ui = $this->src('frontend/js/ui.js');
        self::assertStringContainsString('MODULE_ROLES', $ui);
        self::assertStringContainsString("statistieken: ['admin', 'boekhouding']", $ui);
        self::assertStringContainsString('applyRoleNav', $ui);
        $app = $this->src('frontend/js/app.js');
        self::assertStringContainsString('COLLECTION_ROLES', $app);
        self::assertStringContainsString('mayLoad', $app);
        $inst = $this->src('frontend/js/modules/instellingen.js');
        self::assertStringContainsString("integraties: ['admin']", $inst);
    }

    public function testPortalCustomerNotPersistent(): void
    {
        $portal = $this->src('frontend/portaal/portaal.js');
        self::assertStringNotContainsString(
            "localStorage.setItem('portal_customer'",
            $portal
        );
        self::assertStringNotContainsString(
            "localStorage.setItem('portal_token'",
            $portal
        );
        self::assertStringContainsString(
            "sessionStorage.setItem('portal_customer'",
            $portal
        );
    }

    public function testCsvCellTrimAndPipe(): void
    {
        $utils = $this->src('frontend/js/utils.js');
        self::assertStringContainsString('probe = s.replace', $utils);
    }
}
