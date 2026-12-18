<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Config\Config;
use GaragePro\Core\Controller;
use GaragePro\Core\Database;
use GaragePro\Core\Response;

/**
 * HealthController — Systeemstatus voor monitoring en load-balancer checks.
 *
 * GET /api/v1/health       — volledige health check (auth vereist)
 * GET /api/v1/health/ping  — simpele liveness check (geen auth)
 */
class HealthController extends Controller
{
    private float $startTime;

    public function __construct(?\GaragePro\Core\Request $request = null)
    {
        parent::__construct($request);
        $this->startTime = microtime(true);
    }

    /**
     * GET /api/v1/health/ping
     * Liveness check — geen authenticatie vereist.
     * Geeft 200 terug als de applicatie bereikbaar is.
     */
    public function ping(): Response
    {
        return $this->success([
            'status'    => 'ok',
            'timestamp' => date('c'),
            'demo_mode' => \GaragePro\Config\DemoMode::enabled(),
        ]);
    }

    /**
     * GET /api/v1/health
     * Volledige health check — alleen admin (DB-/PHP-/schijfdetails).
     * Controleert: DB connectie, query latency, schijfruimte, PHP-versie.
     */
    public function check(): Response
    {
        try {
            $this->requirePermission('health', 'index');

            $checks  = [];
            $overall = 'ok';

            // ── Database ──────────────────────────────────────────────────
            $dbStart  = microtime(true);
            $dbStatus = $this->checkDatabase();
            $dbMs     = round((microtime(true) - $dbStart) * 1000, 2);

            $checks['database'] = [
                'status'        => $dbStatus['ok'] ? 'ok' : 'error',
                'latency_ms'    => $dbMs,
                'version'       => $dbStatus['version'] ?? null,
                'message'       => $dbStatus['message'] ?? null,
            ];
            if (!$dbStatus['ok']) {
                $overall = 'error';
            }

            // ── Schijfruimte ──────────────────────────────────────────────
            $uploadDir  = dirname(__DIR__, 2) . '/uploads';
            // Ontbrekende uploads-map mag geen PHP-warnings in de
            // JSON-response lekken; meet dan op de app-map zelf.
            $diskPath   = is_dir($uploadDir) ? $uploadDir : dirname(__DIR__, 2);
            $diskFree   = disk_free_space($diskPath) ?: 0;
            $diskTotal  = disk_total_space($diskPath) ?: 0;
            $diskUsedPct = $diskTotal > 0
                ? round((($diskTotal - $diskFree) / $diskTotal) * 100, 1)
                : 0;

            $diskStatus = $diskUsedPct > 90 ? 'warning' : 'ok';
            if ($diskUsedPct > 95) {
                $diskStatus = 'error';
            }
            if ($diskStatus !== 'ok') {
                $overall = ($overall === 'error') ? 'error' : 'warning';
            }

            $checks['disk'] = [
                'status'       => $diskStatus,
                'free_mb'      => round($diskFree / 1024 / 1024, 1),
                'total_mb'     => round($diskTotal / 1024 / 1024, 1),
                'used_pct'     => $diskUsedPct,
            ];

            // ── Upload directory schrijfbaar ───────────────────────────────
            $uploadWritable = is_writable($uploadDir . '/invoices');
            // Geen 'path': het absolute serverpad hoeft niet in een
            // API-response, ook niet achter auth.
            $checks['uploads'] = [
                'status'   => $uploadWritable ? 'ok' : 'error',
                'writable' => $uploadWritable,
            ];
            if (!$uploadWritable) {
                $overall = 'error';
            }

            // ── PHP ────────────────────────────────────────────────────────
            $checks['php'] = [
                'status'  => 'ok',
                'version' => PHP_VERSION,
                'sapi'    => PHP_SAPI,
                'memory_limit' => ini_get('memory_limit'),
                'max_upload'   => ini_get('upload_max_filesize'),
            ];

            // ── Job queue ─────────────────────────────────────────────────
            $checks['job_queue'] = $this->checkJobQueue();
            if ($checks['job_queue']['status'] === 'error') {
                $overall = 'error';
            }

            // ── Response ──────────────────────────────────────────────────
            $responseMs = round((microtime(true) - $this->startTime) * 1000, 2);

            $payload = [
                'status'        => $overall,
                'timestamp'     => date('c'),
                'response_ms'   => $responseMs,
                'environment'   => Config::getInstance()->get('app.environment', 'production'),
                'checks'        => $checks,
            ];

            $httpCode = match ($overall) {
                'ok'      => 200,
                'warning' => 200,
                default   => 503,
            };

            return $this->success($payload, $httpCode);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->unauthorized($e->getMessage());
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            return $this->forbidden($e->getMessage());
        } catch (\Exception $e) {
            $this->logger->error('Health check exception', ['error' => $e->getMessage()]);
            return $this->success([
                'status'    => 'error',
                'timestamp' => date('c'),
                'message'   => 'Health check uitzondering',
            ], 503);
        }
    }

    private function checkDatabase(): array
    {
        try {
            $db  = Database::getInstance();
            $row = Database::fetchOne('SELECT VERSION() AS v, DATABASE() AS db');
            return [
                'ok'      => true,
                'version' => $row['v'] ?? null,
                'db_name' => $row['db'] ?? null,
            ];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Database niet bereikbaar'];
        }
    }

    private function checkJobQueue(): array
    {
        try {
            $db = Database::getInstance();

            // Controleer of de jobs-tabel bestaat
            $tables = Database::fetchAll("SHOW TABLES LIKE 'jobs'");
            if (empty($tables)) {
                return ['status' => 'warning', 'message' => 'jobs-tabel niet gevonden'];
            }

            $pending = (int) (Database::fetchOne(
                "SELECT COUNT(*) AS c FROM jobs WHERE status = 'pending'"
            )['c'] ?? 0);
            $failed  = (int) (Database::fetchOne('SELECT COUNT(*) AS c FROM failed_jobs')['c'] ?? 0);
            $stuck   = (int) (Database::fetchOne(
                "SELECT COUNT(*) AS c FROM jobs WHERE status = 'processing'
                 AND created_at < NOW() - INTERVAL 30 MINUTE"
            )['c'] ?? 0);

            $status = 'ok';
            if ($failed > 10) {
                $status = 'warning';
            }
            if ($stuck > 0) {
                $status = 'warning';
            }

            return [
                'status'  => $status,
                'pending' => $pending,
                'failed'  => $failed,
                'stuck'   => $stuck,
            ];
        } catch (\Throwable $e) {
            return ['status' => 'warning', 'message' => 'Job queue niet beschikbaar'];
        }
    }
}
