<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit\Validators;

use GaragePro\Validators\UserValidator;
use PHPUnit\Framework\TestCase;

/**
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\GaragePro\Validators\UserValidator::class)]
class UserValidatorTest extends TestCase
{
    // ── Geldige data ────────────────────────────────────────────────────────

    public function testValidNewUser(): void
    {
        $v = new UserValidator(true);
        $result = $v->validate([
            'name'      => 'Jan Janssen',
            'email'     => 'jan@garage.be',
            'password'  => 'Geheim' . 'Wachtwoord1',
            'role'      => 'monteur',
            'is_active' => true,
        ]);
        $this->assertTrue($result, implode(', ', $v->getErrorsFlat()));
    }

    public function testValidUpdateUser(): void
    {
        $v = new UserValidator(false);
        $result = $v->validate(['email' => 'nieuw@garage.be']);
        $this->assertTrue($result, implode(', ', $v->getErrorsFlat()));
    }

    // ── Verplichte velden ────────────────────────────────────────────────────

    public function testRequiredFieldsMissingForNew(): void
    {
        $v = new UserValidator(true);
        $result = $v->validate([]);
        $this->assertFalse($result);
        $errors = $v->getErrors();
        $this->assertArrayHasKey('name', $errors);
        $this->assertArrayHasKey('email', $errors);
        $this->assertArrayHasKey('password', $errors);
    }

    public function testNoRequiredFieldsForUpdate(): void
    {
        $v = new UserValidator(false);
        $result = $v->validate([]);
        $this->assertTrue($result);
    }

    // ── Naam validatie ───────────────────────────────────────────────────────

    public function testNameTooShort(): void
    {
        $v = new UserValidator(false);
        $v->validate(['name' => 'A']);
        $this->assertArrayHasKey('name', $v->getErrors());
    }

    public function testNameTooLong(): void
    {
        $v = new UserValidator(false);
        $v->validate(['name' => str_repeat('A', 101)]);
        $this->assertArrayHasKey('name', $v->getErrors());
    }

    // ── E-mail validatie ────────────────────────────────────────────────────

    public function testInvalidEmail(): void
    {
        $v = new UserValidator(false);
        $v->validate(['email' => 'geen-email']);
        $this->assertArrayHasKey('email', $v->getErrors());
    }

    public function testValidEmail(): void
    {
        $v = new UserValidator(false);
        $result = $v->validate(['email' => 'test@example.com']);
        $this->assertTrue($result);
    }

    // ── Wachtwoord validatie ─────────────────────────────────────────────────

    public function testPasswordTooShort(): void
    {
        $v = new UserValidator(false);
        $v->validate(['password' => 'Ab1']);
        $this->assertArrayHasKey('password', $v->getErrors());
    }

    public function testPasswordNoUppercase(): void
    {
        $v = new UserValidator(false);
        $v->validate(['password' => 'geheim123']);
        $this->assertArrayHasKey('password', $v->getErrors());
    }

    public function testPasswordNoDigit(): void
    {
        $v = new UserValidator(false);
        $v->validate(['password' => 'GeheimWW']);
        $this->assertArrayHasKey('password', $v->getErrors());
    }

    public function testPasswordValid(): void
    {
        $v = new UserValidator(false);
        $result = $v->validate(['password' => 'Geheim' . 'Wachtwoord1']);
        $this->assertTrue($result);
    }

    // ── Rol validatie ────────────────────────────────────────────────────────

    public function testInvalidRole(): void
    {
        $v = new UserValidator(false);
        $v->validate(['role' => 'directeur']);
        $this->assertArrayHasKey('role', $v->getErrors());
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('roleProvider')]
    public function testValidRoles(string $role): void
    {
        $v = new UserValidator(false);
        $result = $v->validate(['role' => $role]);
        $this->assertTrue($result, "Rol '{$role}' moet geldig zijn");
    }

    public static function roleProvider(): array
    {
        return [
            ['admin'],
            ['monteur'],
            ['receptie'],
            ['boekhouding'],
        ];
    }

    // ── is_active validatie ──────────────────────────────────────────────────

    public function testIsActiveInvalidValue(): void
    {
        $v = new UserValidator(false);
        $v->validate(['is_active' => 'ja']);
        $this->assertArrayHasKey('is_active', $v->getErrors());
    }

    public function testIsActiveTrueValid(): void
    {
        $v = new UserValidator(false);
        $result = $v->validate(['is_active' => true]);
        $this->assertTrue($result);
    }
}
