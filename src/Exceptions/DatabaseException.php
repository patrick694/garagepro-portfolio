<?php

declare(strict_types=1);

namespace GaragePro\Exceptions;

/**
 * Databasefout met behoud van SQLSTATE, driver-code en de
 * oorspronkelijke PDOException (GP-036). Database::execute() wikkelde
 * PDOException eerder in een kale DatabaseException, waardoor alle
 * catch (PDOException)-retry-paden (klant-/werkorder-/
 * leveranciersnummer, factuur-422) dood waren en een duplicate of
 * trigger-weigering een 500 werd.
 *
 * De message blijft generiek (geen SQL-internals naar de API);
 * callers beslissen op sqlState()/isDuplicateEntry().
 */
class DatabaseException extends \Exception
{
    public function __construct(
        string $message = 'Database query mislukt',
        private ?string $sqlState = null,
        private ?int $driverCode = null,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function fromPdoException(\PDOException $e, string $message): self
    {
        $info = $e->errorInfo;
        $sqlState = is_array($info) && isset($info[0])
            ? (string) $info[0]
            : (string) $e->getCode();
        $driverCode = is_array($info) && isset($info[1]) ? (int) $info[1] : null;
        return new self(
            $message,
            $sqlState !== '' && $sqlState !== '0' ? $sqlState : null,
            $driverCode,
            $e
        );
    }

    public function sqlState(): ?string
    {
        return $this->sqlState;
    }

    public function driverCode(): ?int
    {
        return $this->driverCode;
    }

    public function hasSqlState(string ...$states): bool
    {
        return $this->sqlState !== null && in_array($this->sqlState, $states, true);
    }

    /**
     * Alleen een echte duplicate-entry (unique-index race), geen
     * andere 23000 zoals een FK-schending: MySQL/MariaDB driver-code
     * 1062. SQLite (unit-tests) meldt UNIQUE-constraints zonder
     * 1062; daar is de previous-message het onderscheid.
     */
    public function isDuplicateEntry(): bool
    {
        if ($this->driverCode === 1062) {
            return true;
        }
        $previous = $this->getPrevious();
        return $this->sqlState === '23000'
            && $previous !== null
            && str_contains($previous->getMessage(), 'UNIQUE constraint');
    }
}
