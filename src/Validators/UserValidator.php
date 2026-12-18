<?php

declare(strict_types=1);

namespace GaragePro\Validators;

class UserValidator extends BaseValidator
{
    private const ROLES = ['admin', 'monteur', 'receptie', 'boekhouding'];

    public function __construct(private bool $isNew = true)
    {
    }

    protected function validateData(array $data): void
    {
        if ($this->isNew) {
            $this->required($data, 'name', 'Naam is verplicht');
            $this->required($data, 'email', 'E-mail is verplicht');
            $this->required($data, 'password', 'Wachtwoord is verplicht');
        }

        if (!empty($data['name'])) {
            $this->minLength($data, 'name', 2, 'Naam moet minstens 2 tekens bevatten');
            $this->maxLength($data, 'name', 100, 'Naam mag max. 100 tekens bevatten');
        }

        if (!empty($data['email'])) {
            $this->email($data, 'email', 'Ongeldig e-mailadres');
            $this->maxLength($data, 'email', 255, 'E-mail mag max. 255 tekens bevatten');
        }

        if (!empty($data['password'])) {
            $this->minLength($data, 'password', 8, 'Wachtwoord moet minstens 8 tekens bevatten');
            if (!is_string($data['password']) || !preg_match('/[A-Z]/', $data['password'])) {
                $this->addError('password', 'Wachtwoord moet minstens 1 hoofdletter bevatten');
            }
            if (!is_string($data['password']) || !preg_match('/[0-9]/', $data['password'])) {
                $this->addError('password', 'Wachtwoord moet minstens 1 cijfer bevatten');
            }
        }

        if (isset($data['role'])) {
            $this->inArray(
                $data,
                'role',
                self::ROLES,
                'Ongeldige rol. Kies uit: ' . implode(', ', self::ROLES)
            );
        }

        if (isset($data['is_active'])) {
            if (!is_bool($data['is_active']) && !in_array($data['is_active'], [0, 1, '0', '1'], true)) {
                $this->addError('is_active', 'is_active moet true of false zijn');
            }
        }
    }
}
