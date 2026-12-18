<?php

declare(strict_types=1);

namespace GaragePro\Validators;

class EmployeeValidator extends BaseValidator
{
    private const ROLES = ['monteur', 'receptie', 'boekhouding', 'admin'];

    public function __construct(private bool $isNew = true)
    {
    }

    protected function validateData(array $data): void
    {
        if ($this->isNew) {
            $this->required($data, 'name', 'Familienaam is verplicht');
        }

        if (!empty($data['name'])) {
            $this->minLength($data, 'name', 2, 'Familienaam moet minstens 2 tekens bevatten');
            $this->maxLength($data, 'name', 100, 'Familienaam mag max. 100 tekens bevatten');
        }

        if (!empty($data['first_name'])) {
            $this->maxLength($data, 'first_name', 100, 'Voornaam mag max. 100 tekens bevatten');
        }

        if (!empty($data['email'])) {
            $this->email($data, 'email', 'Ongeldig e-mailadres voor medewerker');
            $this->maxLength($data, 'email', 255, 'E-mail mag max. 255 tekens bevatten');
        }

        if (!empty($data['phone'])) {
            $this->phone($data, 'phone', 'Ongeldig telefoonnummer');
        }

        if (!empty($data['function_title'])) {
            $this->maxLength($data, 'function_title', 150, 'Functietitel mag max. 150 tekens bevatten');
        }

        if (isset($data['role'])) {
            $this->inArray(
                $data,
                'role',
                self::ROLES,
                'Ongeldige rol. Kies uit: ' . implode(', ', self::ROLES)
            );
        }

        if (isset($data['hourly_rate'])) {
            $this->float($data, 'hourly_rate', 'Uurtarief moet een getal zijn');
            $this->minValue($data, 'hourly_rate', 0, 'Uurtarief mag niet negatief zijn');
            $this->maxValue($data, 'hourly_rate', 999.99, 'Uurtarief lijkt onrealistisch hoog (max 999.99)');
        }

        if (!empty($data['start_date'])) {
            $this->date($data, 'start_date', 'Y-m-d', 'Startdatum heeft ongeldig formaat (verwacht: YYYY-MM-DD)');
        }
    }

    public function validateUpdate(array $data): bool
    {
        $this->isNew = false;
        return $this->validate($data);
    }
}
