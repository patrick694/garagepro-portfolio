<?php

declare(strict_types=1);

namespace GaragePro\Core;

/**
 * Base Service - Abstract class for all services
 */
abstract class Service
{
    protected Logger $logger;

    public function __construct(protected ?Logger $loggerInstance = null)
    {
        $this->logger = $loggerInstance ?? new Logger();
    }

    /**
     * Get logger
     */
    protected function getLogger(): Logger
    {
        return $this->logger;
    }

    /**
     * Log info
     */
    protected function logInfo(string $message, array $context = []): void
    {
        $this->logger->info($message, $context);
    }

    /**
     * Log error
     */
    protected function logError(string $message, array $context = []): void
    {
        $this->logger->error($message, $context);
    }

    /**
     * Log warning
     */
    protected function logWarning(string $message, array $context = []): void
    {
        $this->logger->warning($message, $context);
    }

    /**
     * Log debug
     */
    protected function logDebug(string $message, array $context = []): void
    {
        $this->logger->debug($message, $context);
    }
}
