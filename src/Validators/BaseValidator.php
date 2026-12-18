<?php

declare(strict_types=1);

namespace GaragePro\Validators;

use GaragePro\Exceptions\ValidationException;

/**
 * Base Validator
 */
abstract class BaseValidator
{
    protected array $errors = [];

    public function validate(array $data): bool
    {
        $this->errors = [];
        $this->validateData($data);
        return empty($this->errors);
    }

    abstract protected function validateData(array $data): void;

    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * Get errors as a flat array of strings (for implode usage).
     */
    public function getErrorsFlat(): array
    {
        $flat = [];
        foreach ($this->errors as $field => $messages) {
            foreach ($messages as $msg) {
                $flat[] = "{$field}: {$msg}";
            }
        }
        return $flat;
    }

    protected function addError(string $field, string $message): void
    {
        if (!isset($this->errors[$field])) {
            $this->errors[$field] = [];
        }
        $this->errors[$field][] = $message;
    }

    protected function required(array $data, string $field, ?string $message = null): bool
    {
        if (!array_key_exists($field, $data) || $data[$field] === '' || $data[$field] === null) {
            $this->addError($field, $message ?? 'Dit veld is verplicht');
            return false;
        }
        if (is_array($data[$field]) || is_object($data[$field])) {
            $this->addError($field, 'Moet tekst of een getal zijn');
            return false;
        }
        return true;
    }

    protected function email(array $data, string $field, ?string $message = null): bool
    {
        if (isset($data[$field]) && (!is_string($data[$field]) || !filter_var($data[$field], FILTER_VALIDATE_EMAIL))) {
            $this->addError($field, $message ?? 'Ongeldig e-mailadres');
            return false;
        }
        return true;
    }

    protected function minLength(array $data, string $field, int $length, ?string $message = null): bool
    {
        if (
            isset($data[$field]) && (!is_scalar($data[$field]) || is_bool($data[$field])
            || mb_strlen((string) $data[$field]) < $length)
        ) {
            $this->addError($field, $message ?? "Moet minstens {$length} tekens bevatten");
            return false;
        }
        return true;
    }

    protected function maxLength(array $data, string $field, int $length, ?string $message = null): bool
    {
        if (
            isset($data[$field]) && (!is_scalar($data[$field]) || is_bool($data[$field])
            || mb_strlen((string) $data[$field]) > $length)
        ) {
            $this->addError($field, $message ?? "Mag maximaal {$length} tekens bevatten");
            return false;
        }
        return true;
    }

    protected function numeric(array $data, string $field, ?string $message = null): bool
    {
        if (isset($data[$field]) && !is_numeric($data[$field])) {
            $this->addError($field, $message ?? 'Moet een getal zijn');
            return false;
        }
        return true;
    }

    protected function inArray(array $data, string $field, array $allowedValues, ?string $message = null): bool
    {
        if (isset($data[$field]) && !in_array($data[$field], $allowedValues, true)) {
            $this->addError($field, $message ?? 'Ongeldige waarde');
            return false;
        }
        return true;
    }

    protected function url(array $data, string $field, ?string $message = null): bool
    {
        if (isset($data[$field]) && (!is_string($data[$field]) || !filter_var($data[$field], FILTER_VALIDATE_URL))) {
            $this->addError($field, $message ?? 'Ongeldige URL');
            return false;
        }
        return true;
    }

    protected function minValue(array $data, string $field, int|float $min, ?string $message = null): bool
    {
        if (isset($data[$field]) && (!is_numeric($data[$field]) || $data[$field] < $min)) {
            $this->addError($field, $message ?? "Moet minstens {$min} zijn");
            return false;
        }
        return true;
    }

    protected function maxValue(array $data, string $field, int|float $max, ?string $message = null): bool
    {
        if (isset($data[$field]) && (!is_numeric($data[$field]) || $data[$field] > $max)) {
            $this->addError($field, $message ?? "Mag maximaal {$max} zijn");
            return false;
        }
        return true;
    }

    protected function integer(array $data, string $field, ?string $message = null): bool
    {
        // Bool telt niet als 1, een array niet als id 1, "12abc" niet
        // als 12: alleen int, integrale float of een cijfer-string.
        $value = $data[$field] ?? null;
        $isInteger = is_int($value)
            || (is_float($value) && floor($value) === $value)
            || (is_string($value) && preg_match('/^-?\d+$/', $value) === 1);
        if (isset($data[$field]) && !$isInteger) {
            $this->addError($field, $message ?? 'Moet een geheel getal zijn');
            return false;
        }
        return true;
    }

    protected function float(array $data, string $field, ?string $message = null): bool
    {
        if (isset($data[$field]) && !is_float($data[$field]) && !is_numeric($data[$field])) {
            $this->addError($field, $message ?? 'Moet een getal zijn');
            return false;
        }
        return true;
    }

    protected function phone(array $data, string $field, ?string $message = null): bool
    {
        if (isset($data[$field])) {
            $pattern = '/^[\+]?[(]?[0-9]{3}[)]?[-\s\.]?[0-9]{3}[-\s\.]?[0-9]{4,6}$/';
            if (
                !is_string($data[$field]) && !is_int($data[$field])
                || !preg_match($pattern, (string)$data[$field])
            ) {
                $this->addError($field, $message ?? 'Ongeldig telefoonnummer');
                return false;
            }
        }
        return true;
    }

    protected function date(array $data, string $field, string $format = 'Y-m-d', ?string $message = null): bool
    {
        if (isset($data[$field])) {
            $parsed = is_string($data[$field])
                ? \DateTime::createFromFormat($format, $data[$field])
                : false;
            if ($parsed === false || $parsed->format($format) !== $data[$field]) {
                $this->addError($field, $message ?? "Ongeldige datum (verwacht formaat {$format})");
                return false;
            }
        }
        return true;
    }
}
