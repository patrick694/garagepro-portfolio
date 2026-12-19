<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Services\GoogleCalendarService;
use PHPUnit\Framework\TestCase;

/**
 * Hardcore batch 2: Google OAuth one-time state, portaal hash-only
 * tokens, token_version voor staff + portaal, re-auth bij 2FA.
 */
class HardcoreAuthTest extends TestCase
{
    private function src(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $path);
    }

    public function testGoogleStatePayloadRejectsFutureAndStale(): void
    {
        $now = 1_800_000_000;
        $base = ['user_id' => 3, 'nonce' => 'abc'];
        self::assertTrue(GoogleCalendarService::statePayloadValid($base + ['ts' => $now], $now));
        self::assertTrue(
            GoogleCalendarService::statePayloadValid($base + ['ts' => $now - 600], $now)
        );
        // Toekomstige timestamp: vroeger geaccepteerd, nu niet.
        self::assertFalse(
            GoogleCalendarService::statePayloadValid($base + ['ts' => $now + 3600], $now)
        );
        self::assertFalse(
            GoogleCalendarService::statePayloadValid($base + ['ts' => $now - 601], $now)
        );
        self::assertFalse(GoogleCalendarService::statePayloadValid(['ts' => $now], $now));
        self::assertFalse(
            GoogleCalendarService::statePayloadValid(['user_id' => 3, 'ts' => $now], $now)
        );
    }

    public function testGoogleOauthServerSideOneTimeState(): void
    {
        $service = $this->src('src/Services/GoogleCalendarService.php');
        self::assertStringContainsString('google_oauth_states', $service);
        self::assertStringContainsString('function consumeState', $service);
        self::assertStringContainsString('used_at IS NULL AND expires_at > NOW()', $service);
        self::assertStringContainsString('binder_hash', $service);
        // Minimale scopes, geen granted-scopes meenemen.
        self::assertStringContainsString('CALENDAR_EVENTS', $service);
        self::assertStringNotContainsString('addScope(GoogleCalendar::CALENDAR)', $service);
        self::assertStringContainsString('setIncludeGrantedScopes(false)', $service);

        $controller = $this->src('src/Controllers/GoogleCalendarController.php');
        self::assertStringContainsString('gp_google_oauth_binder', $controller);
        self::assertStringContainsString('consumeState', $controller);
        self::assertStringContainsString('google-callback:', $controller);
        self::assertStringNotContainsString('verifyState', $controller);
    }

    public function testPortalTokensHashOnlyAndAtomic(): void
    {
        $auth = $this->src('src/Controllers/CustomerPortalAuthController.php');
        // Geen hash-als-token legacy fallback meer.
        self::assertStringNotContainsString('IN (?, ?)', $auth);
        self::assertStringContainsString('invite_token = ?', $auth);
        self::assertStringContainsString('reset_token = ?', $auth);
        // Atomair consumeren + token_version bump.
        self::assertStringContainsString('AND invite_token = ? AND invite_expires > NOW()', $auth);
        self::assertStringContainsString('AND reset_token = ? AND reset_expires > NOW()', $auth);
        self::assertStringContainsString('token_version = token_version + 1', $auth);
        // Reset heeft rate-limit.
        self::assertStringContainsString('portal_reset:', $auth);

        $migration = $this->src('database/migration_v45_auth_hardening.sql');
        self::assertStringContainsString("NOT REGEXP '^[0-9a-f]{64}$'", $migration);
        self::assertStringContainsString('google_oauth_states', $migration);
        $init = $this->src('database/docker_init.sql');
        self::assertStringContainsString('migration_v45_auth_hardening.sql', $init);
        self::assertStringContainsString('CREATE TABLE IF NOT EXISTS google_oauth_states', $init);
    }

    public function testTokenVersionEnforcedEverywhere(): void
    {
        // GP-053: gedeelde StaffAuthenticator voor middleware + fallback.
        $staff = $this->src('src/Core/StaffAuthenticator.php');
        self::assertStringContainsString("payload['tv']", $staff);
        self::assertStringContainsString('token_version', $staff);
        $portal = $this->src('src/Middleware/CustomerPortalMiddleware.php');
        self::assertStringContainsString("payload['tv']", $portal);

        // Uitgifte draagt tv.
        foreach (
            [
            'src/Controllers/AuthController.php',
            'src/Controllers/CustomerPortalAuthController.php',
            'src/Controllers/CustomerPortalController.php',
            'src/Core/Auth.php',
            ] as $file
        ) {
            self::assertMatchesRegularExpression("/'tv'\\s*=>/", $this->src($file), $file);
        }
        // Bump bij wachtwoord/2FA-wijziging.
        self::assertStringContainsString(
            'token_version = token_version + 1',
            $this->src('src/Controllers/UserController.php')
        );
        self::assertStringContainsString(
            'bumpTokenVersion',
            $this->src('src/Services/TwoFactorService.php')
        );
        self::assertStringContainsString(
            'token_version = token_version + 1',
            $this->src('src/Controllers/CustomerPortalController.php')
        );
    }

    public function testReauthForSensitiveActions(): void
    {
        $twoFactor = $this->src('src/Controllers/TwoFactorController.php');
        self::assertStringContainsString('verifyCurrentPassword', $twoFactor);
        self::assertStringContainsString('reauthRequired()', $twoFactor);
        // Verse tokens na 2FA-wijziging in de response.
        self::assertStringContainsString('freshTokens', $twoFactor);

        $users = $this->src('src/Controllers/UserController.php');
        self::assertStringContainsString('current_password', $users);
        self::assertStringContainsString('REAUTH_REQUIRED', $users);
    }
}
