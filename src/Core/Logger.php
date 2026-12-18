<?php

declare(strict_types=1);

namespace GaragePro\Core;

use GaragePro\Config\Config;

/**
 * Logger — structured JSON logging with per-request trace context.
 *
 * Every log line is a JSON object on a single line (NDJSON):
 *
 *   {"timestamp":"2026-02-18T19:30:00+01:00","level":"INFO","message":"...",
 *    "request_id":"uuid","user_id":5,"user_role":"admin","context":{...}}
 *
 * Use Logger::request() for the access-log entry (method, path, status, duration_ms).
 */
class Logger
{
    /** Level name → numeric priority */
    private const LEVELS = ['DEBUG' => 0, 'INFO' => 1, 'WARNING' => 2, 'ERROR' => 3];

    private string $logPath;

    public function __construct(?string $channel = null)
    {
        $config        = Config::getInstance();
        $this->logPath = rtrim($config->get('logging.path'), '/') . '/' . ($channel ? preg_replace('/[^a-z0-9_-]/i', '', $channel) : 'app') . '.log';

        $dir = dirname($this->logPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
    }

    // ── Public API ────────────────────────────────────────────────────

    public function debug(string $message, array $context = []): void
    {
        $this->log('DEBUG', $message, $context);
    }

    public function info(string $message, array $context = []): void
    {
        $this->log('INFO', $message, $context);
    }

    public function warning(string $message, array $context = []): void
    {
        $this->log('WARNING', $message, $context);
    }

    public function error(string $message, array $context = []): void
    {
        $this->log('ERROR', $message, $context);
    }

    /**
     * Emit a structured access-log entry (one per request).
     * Called by Router::dispatch() after the response is ready.
     */
    public function request(int $statusCode, float $durationMs): void
    {
        $level = match (true) {
            $statusCode >= 500 => 'ERROR',
            $statusCode >= 400 => 'WARNING',
            default            => 'INFO',
        };

        $payload = array_merge(
            ['message' => 'request'],
            RequestContext::snapshot(),
            ['status' => $statusCode, 'duration_ms' => $durationMs]
        );

        // Client IP via SecurityHelper: X-Forwarded-For telt alleen
        // achter een vertrouwde proxy (TRUSTED_PROXIES), anders kon
        // elke client zijn log-IP vervalsen.
        $payload['ip'] = \GaragePro\Utils\SecurityHelper::getClientIp();

        $this->writeJson($level, $payload);
    }

    // ── Internal ──────────────────────────────────────────────────────

    private function log(string $level, string $message, array $context): void
    {
        if (!isset(self::LEVELS[$level])) {
            $level = 'INFO';
        }

        // Respect minimum configured level
        $config   = Config::getInstance();
        $minLevel = strtoupper($config->get('logging.level', 'INFO'));
        if (!isset(self::LEVELS[$minLevel])) {
            $minLevel = 'INFO';
        }
        if (self::LEVELS[$level] < self::LEVELS[$minLevel]) {
            return;
        }

        $payload = array_merge(
            ['message' => $message],
            RequestContext::snapshot()
        );

        if (!empty($context)) {
            $payload['context'] = $context;
        }

        $this->writeJson($level, $payload);
    }

    /**
     * Write one NDJSON line to the log file.
     */
    private function writeJson(string $level, array $payload): void
    {
        $line = json_encode(
            array_merge(
                ['timestamp' => date('c'), 'level' => $level],
                $payload
            ),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );

        error_log($line . PHP_EOL, 3, $this->logPath);
    }
}
