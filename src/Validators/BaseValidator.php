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

    protected function required(array $data, string $field): bool
    {
        if (!array_key_exists($field, $data) || $data[$field] === '' || $data[$field] === null) {
            $this->addError($field, "Field is required");
            return false;
        }
        return true;
    }

    protected function email(array $data, string $field): bool
    {
        if (isset($data[$field]) && !filter_var($data[$field], FILTER_VALIDATE_EMAIL)) {
            $this->addError($field, "Invalid email format");
            return false;
        }
        return true;
    }

    protected function minLength(array $data, string $field, int $length): bool
    {
        if (isset($data[$field]) && mb_strlen((string) $data[$field]) < $length) {
            $this->addError($field, "Must be at least {$length} characters");
            return false;
        }
        return true;
    }

    protected function maxLength(array $data, string $field, int $length): bool
    {
        if (isset($data[$field]) && mb_strlen((string) $data[$field]) > $length) {
            $this->addError($field, "Cannot exceed {$length} characters");
            return false;
        }
        return true;
    }

    protected function numeric(array $data, string $field): bool
    {
        if (isset($data[$field]) && !is_numeric($data[$field])) {
            $this->addError($field, "Must be numeric");
            return false;
        }
        return true;
    }

    protected function inArray(array $data, string $field, array $allowedValues): bool
    {
        if (isset($data[$field]) && !in_array($data[$field], $allowedValues, true)) {
            $this->addError($field, "Invalid value");
            return false;
        }
        return true;
    }

    protected function url(array $data, string $field): bool
    {
        if (isset($data[$field]) && !filter_var($data[$field], FILTER_VALIDATE_URL)) {
            $this->addError($field, "Invalid URL format");
            return false;
        }
        return true;
    }

    protected function minValue(array $data, string $field, int|float $min): bool
    {
        if (isset($data[$field]) && $data[$field] < $min) {
            $this->addError($field, "Must be at least {$min}");
            return false;
        }
        return true;
    }

    protected function maxValue(array $data, string $field, int|float $max): bool
    {
        if (isset($data[$field]) && $data[$field] > $max) {
            $this->addError($field, "Cannot exceed {$max}");
            return false;
        }
        return true;
    }

    protected function integer(array $data, string $field): bool
    {
        if (isset($data[$field]) && !is_int($data[$field]) && !ctype_digit((string)$data[$field])) {
            $this->addError($field, "Must be an integer");
            return false;
        }
        return true;
    }

    protected function float(array $data, string $field): bool
    {
        if (isset($data[$field]) && !is_float($data[$field]) && !is_numeric($data[$field])) {
            $this->addError($field, "Must be a number");
            return false;
        }
        return true;
    }

    protected function phone(array $data, string $field): bool
    {
        if (isset($data[$field])) {
            $pattern = '/^[\+]?[(]?[0-9]{3}[)]?[-\s\.]?[0-9]{3}[-\s\.]?[0-9]{4,6}$/';
            if (!preg_match($pattern, (string)$data[$field])) {
                $this->addError($field, "Invalid phone number format");
                return false;
            }
        }
        return true;
    }

    protected function date(array $data, string $field, string $format = 'Y-m-d'): bool
    {
        if (isset($data[$field])) {
            $parsed = \DateTime::createFromFormat($format, (string)$data[$field]);
            if ($parsed === false || $parsed->format($format) !== $data[$field]) {
                $this->addError($field, "Invalid date format (expected {$format})");
                return false;
            }
        }
        return true;
    }
}
