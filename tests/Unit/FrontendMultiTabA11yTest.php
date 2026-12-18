<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Bewaakt de multi-tab refresh-serialisatie (voorkomt reuse-logout als
 * twee tabbladen tegelijk roteren) en de basis-toegankelijkheid van de
 * frontend (toetsenbordnav, modal-focus, aria).
 */
class FrontendMultiTabA11yTest extends TestCase
{
    private function src(string $rel): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $rel);
    }

    public function testRefreshSerializedAcrossTabs(): void
    {
        $auth = $this->src('frontend/js/auth.js');
        self::assertStringContainsString("navigator.locks.request('garagepro-refresh'", $auth);
        self::assertStringContainsString('adoptStoredTokens', $auth);
        self::assertStringContainsString("addEventListener('storage'", $auth);
        // Binnen de lock wordt localStorage herlezen vóór er geroteerd wordt.
        $lockPos = strpos($auth, 'garagepro-refresh');
        $adoptPos = strpos($auth, 'adoptStoredTokens() && refreshToken !== tokenAtStart');
        self::assertNotFalse($lockPos);
        self::assertNotFalse($adoptPos);
        self::assertGreaterThan($lockPos, $adoptPos);
    }

    public function testAccessibilityBasics(): void
    {
        $ui = $this->src('frontend/js/ui.js');
        self::assertStringContainsString("setAttribute('tabindex', '0')", $ui);
        self::assertStringContainsString("setAttribute('aria-current', 'page')", $ui);
        self::assertStringContainsString("setAttribute('role', 'dialog')", $ui);
        self::assertStringContainsString("setAttribute('aria-modal', 'true')", $ui);
        self::assertStringContainsString("setAttribute('aria-label', 'Sluiten')", $ui);
        self::assertStringContainsString(':focus-visible', $this->src('frontend/css/garagepro.css'));
    }
}
