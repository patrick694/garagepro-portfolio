<?php

declare(strict_types=1);

namespace GaragePro\Exceptions;

class AuthorizationException extends \Exception
{
    public function __construct(
        string $message = '',
        private string $errorCode = 'FORBIDDEN',
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, 0, $previous);
    }

    /** API-foutcode voor de 403-response (bv. PASSWORD_CHANGE_REQUIRED). */
    public function errorCode(): string
    {
        return $this->errorCode;
    }
}
