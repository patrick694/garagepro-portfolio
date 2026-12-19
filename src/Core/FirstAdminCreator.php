<?php

declare(strict_types=1);

namespace GaragePro\Core;

/**
 * Eerste-admin-aanmaak voor een seed-vrije productie-installatie
 * (GP-001). Productie seedt geen demo-admin meer, dus maakt de
 * operator de eerste admin expliciet aan via bin/create-admin.php.
 *
 * Veiligheidsregels:
 * - alleen als er nog géén enkele user bestaat (daarna loopt
 *   gebruikersbeheer via de UI; dit is geen achterdeur om later
 *   extra admins te minten);
 * - sterk tijdelijk wachtwoord (PasswordPolicy: min. 12 tekens,
 *   hoofdletter en cijfer, nooit het publieke demo-wachtwoord);
 * - must_change_password=1, zodat de eerste login in echte
 *   productie alleen het wachtwoord kan wijzigen (restricted
 *   sessie, zie BootGuard/StaffAuthenticator).
 */
final class FirstAdminCreator
{
    public const MIN_PASSWORD_LENGTH = \GaragePro\Utils\PasswordPolicy::MIN_LENGTH;

    /**
     * @return list<string> validatiefouten (leeg = ok)
     */
    public static function validate(string $email, string $name, string $password): array
    {
        $errors = [];
        $email = trim($email);
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors[] = 'ongeldig e-mailadres';
        }
        if (trim($name) === '') {
            $errors[] = 'naam is verplicht';
        }
        foreach (\GaragePro\Utils\PasswordPolicy::errors($password) as $error) {
            $errors[] = lcfirst($error);
        }
        if (strtolower($password) === 'demo1234') {
            $errors[] = 'het publieke demo-wachtwoord is niet toegestaan';
        }
        $localPart = strtolower((string) strstr($email, '@', true));
        if ($localPart !== '' && strtolower($password) === $localPart) {
            $errors[] = 'wachtwoord mag niet gelijk zijn aan het e-mailadres';
        }
        return $errors;
    }

    /**
     * Maak de eerste admin aan. Gooit RuntimeException als er al
     * users bestaan of de invoer ongeldig is.
     */
    public static function create(string $email, string $name, string $password): int
    {
        $errors = self::validate($email, $name, $password);
        if ($errors !== []) {
            throw new \RuntimeException(implode('; ', $errors));
        }

        $existing = Database::fetchOne('SELECT COUNT(*) AS c FROM users');
        if ((int) ($existing['c'] ?? 0) > 0) {
            throw new \RuntimeException(
                'er bestaan al gebruikers; maak extra accounts via de UI '
                . '(Instellingen > Gebruikers), niet via create-admin'
            );
        }

        Database::execute(
            'INSERT INTO users '
            . '(email, password_hash, name, role, is_active, must_change_password, created_at) '
            . 'VALUES (:email, :password_hash, :name, \'admin\', 1, 1, NOW())',
            [
                ':email' => trim($email),
                ':password_hash' => (new Auth())->hashPassword($password),
                ':name' => trim($name),
            ]
        );
        return (int) Database::lastInsertId();
    }
}
