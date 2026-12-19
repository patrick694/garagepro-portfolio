<?php

declare(strict_types=1);

namespace GaragePro\Utils;

/**
 * Eén wachtwoordbeleid voor elk wachtwoord dat gezet wordt:
 * staff-accounts (aanmaken/registeren/wijzigen), de eerste
 * admin en het klantenportaal (activeren/resetten/wijzigen).
 *
 * Eerder was het minimum overal 8 tekens, met hoofdletter+cijfer
 * alleen voor staff en helemaal geen complexiteit in het
 * portaal; de eerste admin eiste al 12. Nu geldt overal
 * minimaal 12 tekens met minstens 1 hoofdletter en 1 cijfer.
 * Bestaande wachtwoorden blijven gewoon werken (login controleert
 * het beleid niet); het geldt alleen bij het zetten van een
 * nieuw wachtwoord.
 */
final class PasswordPolicy
{
    public const MIN_LENGTH = 12;

    /** @return list<string> validatiefouten (leeg = ok) */
    public static function errors(string $password): array
    {
        $errors = [];
        if (mb_strlen($password) < self::MIN_LENGTH) {
            $errors[] = 'Wachtwoord moet minstens ' . self::MIN_LENGTH
                . ' tekens bevatten';
        }
        if (!preg_match('/[A-Z]/', $password)) {
            $errors[] = 'Wachtwoord moet minstens 1 hoofdletter bevatten';
        }
        if (!preg_match('/[0-9]/', $password)) {
            $errors[] = 'Wachtwoord moet minstens 1 cijfer bevatten';
        }
        return $errors;
    }

    public static function isValid(string $password): bool
    {
        return self::errors($password) === [];
    }
}
