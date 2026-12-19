<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Core\FirstAdminCreator;
use GaragePro\Utils\LoginThrottle;
use GaragePro\Utils\PasswordPolicy;
use GaragePro\Validators\UserValidator;
use PHPUnit\Framework\TestCase;

/**
 * GP-065 + externe audit punt 9:
 *
 * - Login-throttling koppelt IP+e-mail (paar-limiet), zodat een
 *   aanvaller het slachtoffer niet vanaf een ander IP kan
 *   buitensluiten (lockout-DoS) en een geslaagde login de
 *   IP-teller niet meer reset (password spraying met een geldig
 *   account tussendoor). Progressieve vertraging bovenop de
 *   harde limieten. Rate-limit checks staan vóór de user-lookup.
 * - Eén wachtwoordbeleid (min. 12 tekens, hoofdletter, cijfer)
 *   voor staff, eerste admin en klantenportaal.
 * - TRUSTED_PROXIES staat bovenaan de productie-checklist.
 */
class Gp065LoginThrottlePasswordTest extends TestCase
{
    private function source(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $path);
    }

    public function testThrottleLimietenVoorkomenLockoutDosEnSpraying(): void
    {
        // Paar (IP+e-mail) is de strakke limiet: brute force vanaf
        // één IP tegen één account stopt snel, maar het slachtoffer
        // vanaf het eigen IP heeft een eigen paar-teller.
        self::assertSame(5, LoginThrottle::PAIR_MAX);
        // IP- en e-mail-globale limieten liggen ruim hoger dan de
        // oude 5/10: gedeelde NAT (garage) en lockout-DoS tegen één
        // e-mailadres worden zo veel moeilijker, terwijl spraying
        // over accounts heen per IP begrensd blijft.
        self::assertGreaterThan(5, LoginThrottle::IP_MAX);
        self::assertGreaterThan(10, LoginThrottle::EMAIL_MAX);
        self::assertSame(300, LoginThrottle::WINDOW_SECONDS);

        $keys = LoginThrottle::keys('login', '203.0.113.7', 'Baas@Garage.be');
        self::assertSame('login:203.0.113.7', $keys['ip']);
        self::assertSame('login-email:baas@garage.be', $keys['email']);
        self::assertSame('login-pair:203.0.113.7:baas@garage.be', $keys['pair']);
        // Ander IP = andere paar-sleutel (geen lockout van slachtoffer).
        $other = LoginThrottle::keys('login', '198.51.100.9', 'baas@garage.be');
        self::assertNotSame($keys['pair'], $other['pair']);
        self::assertSame($keys['email'], $other['email']);
    }

    public function testProgressieveVertraging(): void
    {
        self::assertSame(0.0, LoginThrottle::delaySeconds(1, 1));
        self::assertSame(0.0, LoginThrottle::delaySeconds(2, 5));
        self::assertGreaterThan(0.0, LoginThrottle::delaySeconds(3, 3));
        self::assertGreaterThan(
            LoginThrottle::delaySeconds(3, 3),
            LoginThrottle::delaySeconds(4, 4)
        );
        self::assertGreaterThan(
            LoginThrottle::delaySeconds(4, 4),
            LoginThrottle::delaySeconds(5, 5)
        );
        // Ook veel pogingen tegen één e-mail vanaf wisselende IPs
        // (paar-teller laag) vertragen progressief, met een cap
        // zodat workers niet eindeloos bezet blijven.
        self::assertGreaterThan(0.0, LoginThrottle::delaySeconds(1, 15));
        self::assertLessThanOrEqual(2.0, LoginThrottle::delaySeconds(99, 999));
    }

    public function testStaffLoginThrottleVoorLookupEnAlleenPaarReset(): void
    {
        $auth = $this->source('src/Controllers/AuthController.php');
        $loginStart = strpos($auth, 'function login()');
        self::assertNotFalse($loginStart);
        $login = substr($auth, (int) $loginStart, 6000);
        $pairCheck = strpos($login, "LoginThrottle::keys('login'");
        $lookup = strpos($login, 'FROM users WHERE email');
        self::assertNotFalse($pairCheck);
        self::assertNotFalse($lookup);
        self::assertLessThan($lookup, $pairCheck, 'rate-limit checks moeten vóór de user-lookup staan');
        self::assertStringContainsString('delaySeconds', $login);
        // Alleen de paar-teller reset na succes: IP/e-mail niet
        // volledig resetten (spraying / lockout-DoS, GP-065).
        self::assertStringContainsString("RateLimiter::reset(\$keys['pair'])", $login);
        self::assertStringNotContainsString('RateLimiter::reset("login:{$ip}")', $login);
        self::assertStringNotContainsString("RateLimiter::reset('login-email:'", $login);
    }

    public function testPortalLoginZelfdeThrottle(): void
    {
        $portal = $this->source('src/Controllers/CustomerPortalAuthController.php');
        self::assertStringContainsString("LoginThrottle::keys('portal_login'", $portal);
        self::assertStringContainsString("RateLimiter::reset(\$keys['pair'])", $portal);
        self::assertStringNotContainsString('RateLimiter::reset("portal_login:{$ip}")', $portal);
        self::assertStringNotContainsString("RateLimiter::reset('portal_login-email:'", $portal);
        $pairCheck = strpos($portal, "LoginThrottle::keys('portal_login'");
        $lookup = strpos($portal, 'FROM customer_portal_accounts');
        self::assertNotFalse($pairCheck);
        self::assertNotFalse($lookup);
        self::assertLessThan($lookup, $pairCheck);
    }

    public function testWachtwoordbeleidMinimum12Overal(): void
    {
        self::assertSame(12, PasswordPolicy::MIN_LENGTH);
        self::assertSame([], PasswordPolicy::errors('EenSterkWachtwoord1'));
        self::assertNotSame([], PasswordPolicy::errors('Kort1A')); // te kort
        self::assertNotSame([], PasswordPolicy::errors('alleenonderkast1')); // geen hoofdletter
        self::assertNotSame([], PasswordPolicy::errors('GeenCijferHier')); // geen cijfer
        self::assertStringContainsString(
            '12',
            implode(' ', PasswordPolicy::errors('Kort1A'))
        );

        // UserValidator (admin maakt staff-account aan).
        $validator = new UserValidator(false);
        self::assertFalse($validator->validate(['password' => 'Geheim1!']));
        self::assertArrayHasKey('password', $validator->getErrors());
        $validator2 = new UserValidator(false);
        self::assertTrue($validator2->validate(['password' => 'Geheim' . 'Wachtwoord1']));

        // Eerste admin: zelfde minimum + complexiteit.
        self::assertSame(12, FirstAdminCreator::MIN_PASSWORD_LENGTH);
        self::assertNotSame([], FirstAdminCreator::validate('baas@garage.be', 'Baas', 'kortwachtwoord1'));
        self::assertSame([], FirstAdminCreator::validate('baas@garage.be', 'Baas', 'EenSterkWachtwoord1'));

        // Alle wachtwoord-zettende endpoints gebruiken het beleid.
        foreach (
            [
                'src/Controllers/AuthController.php',
                'src/Controllers/UserController.php',
                'src/Controllers/CustomerPortalAuthController.php',
                'src/Controllers/CustomerPortalController.php',
                'src/Validators/UserValidator.php',
                'src/Core/FirstAdminCreator.php',
            ] as $file
        ) {
            self::assertStringContainsString(
                'PasswordPolicy::',
                $this->source($file),
                $file . ' moet PasswordPolicy gebruiken'
            );
        }
        // Geen losse 8-tekens-checks meer in de backend.
        foreach (
            [
                'src/Controllers/AuthController.php',
                'src/Controllers/UserController.php',
                'src/Controllers/CustomerPortalAuthController.php',
                'src/Controllers/CustomerPortalController.php',
                'src/Validators/UserValidator.php',
            ] as $file
        ) {
            self::assertStringNotContainsString(
                '< 8',
                $this->source($file),
                $file . ' heeft nog een losse minimum-8-check'
            );
        }
    }

    public function testTrustedProxiesBovenaanProdChecklist(): void
    {
        $security = $this->source('docs/SECURITY.md');
        $checklist = strpos($security, 'Mandatory first-boot checklist');
        self::assertNotFalse($checklist);
        $section = substr($security, (int) $checklist, 3000);
        $trusted = strpos($section, 'TRUSTED_PROXIES');
        $demoLogin = strpos($section, 'DEMO_CREDENTIALS_BLOCKED');
        self::assertNotFalse($trusted, 'TRUSTED_PROXIES ontbreekt in de checklist');
        self::assertNotFalse($demoLogin);
        self::assertLessThan(
            $demoLogin,
            $trusted,
            'TRUSTED_PROXIES moet bovenaan de prod-checklist staan'
        );
    }
}
