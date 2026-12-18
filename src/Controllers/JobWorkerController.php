<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Config\Config;
use GaragePro\Core\Controller;
use GaragePro\Core\Response;
use GaragePro\Services\JobQueue;

/**
 * JobWorkerController — verwerkt de async job-wachtrij.
 *
 * Beveiligd met X-Cron-Key header (zelfde mechanisme als AutomationController).
 * Routes zijn enkel bereikbaar door de cron-job of admin.
 *
 * Endpoints:
 *   POST /api/v1/jobs/work          — verwerk wachtrij (optioneel ?queue=email&limit=20)
 *   POST /api/v1/jobs/work/{queue}  — verwerk één specifieke wachtrij
 *   GET  /api/v1/jobs/stats         — statistieken
 *   GET  /api/v1/jobs/failed        — lijst mislukte jobs
 *   POST /api/v1/jobs/retry/{id}    — herstart mislukte job
 *   DELETE /api/v1/jobs/purge       — verwijder oude afgeronde jobs
 */
class JobWorkerController extends Controller
{
    // ── Auth helper ──────────────────────────────────────────────────────────

    /**
     * Accepteert zowel cron-key (X-Cron-Key header) als gewone JWT (admin).
     */
    private function authorize(): bool
    {
        // Cron-key pad (voor cron-script)
        $cronKey = (string) Config::getInstance()->get('security.cron_secret', '');
        $headerKey = $this->getRequest()->getHeader('X-Cron-Key');
        if ($cronKey && $headerKey && hash_equals($cronKey, (string) $headerKey)) {
            return true;
        }

        // JWT pad (admin via API)
        try {
            $user = $this->requirePermission('admin', 'manage');
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    private function authError(): Response
    {
        return $this->error('Ongeautoriseerd', 'AUTH_ERROR', [], 401);
    }

    // ── Endpoints ────────────────────────────────────────────────────────────

    /**
     * POST /api/v1/jobs/work
     * Verwerkt alle beschikbare jobs (of gefilterd op ?queue=).
     */
    public function work(): Response
    {
        if (!$this->authorize()) {
            return $this->authError();
        }

        $queue = $this->getRequest()->getQuery('queue') ?: null;
        $limit = (int) ($this->getRequest()->getQuery('limit') ?? 50);
        $limit = max(1, min($limit, 200));

        $started = microtime(true);
        $stats   = JobQueue::processAll($queue, $limit);
        $elapsed = round(microtime(true) - $started, 3);

        return $this->success(array_merge($stats, [
            'queue'      => $queue ?? 'all',
            'elapsed_ms' => (int) ($elapsed * 1000),
        ]));
    }

    /**
     * POST /api/v1/jobs/work/{queue}
     * Verwerkt één specifieke wachtrij.
     */
    public function workQueue(): Response
    {
        if (!$this->authorize()) {
            return $this->authError();
        }

        $queue = $this->getRequest()->getParam('queue');
        $limit = (int) ($this->getRequest()->getQuery('limit') ?? 50);

        $started = microtime(true);
        $stats   = JobQueue::processAll($queue, $limit);
        $elapsed = round(microtime(true) - $started, 3);

        return $this->success(array_merge($stats, [
            'queue'      => $queue,
            'elapsed_ms' => (int) ($elapsed * 1000),
        ]));
    }

    /**
     * GET /api/v1/jobs/stats
     */
    public function stats(): Response
    {
        if (!$this->authorize()) {
            return $this->authError();
        }
        return $this->success(JobQueue::stats());
    }

    /**
     * GET /api/v1/jobs/failed
     */
    public function failed(): Response
    {
        if (!$this->authorize()) {
            return $this->authError();
        }

        $limit = (int) ($this->getRequest()->getQuery('limit') ?? 50);
        return $this->success([
            'failed_jobs' => JobQueue::listFailed($limit),
        ]);
    }

    /**
     * POST /api/v1/jobs/retry/{id}
     */
    public function retry(): Response
    {
        if (!$this->authorize()) {
            return $this->authError();
        }

        $id = (int) $this->getRequest()->getParam('id');

        try {
            $newId = JobQueue::retry($id);
            return $this->success([
                'message'  => "Job #{$id} opnieuw ingepland als #{$newId}.",
                'new_job_id' => $newId,
            ]);
        } catch (\Exception $e) {
            return $this->handleInternalError('Job retry error', $e);
        }
    }

    /**
     * DELETE /api/v1/jobs/purge
     * Verwijder afgeronde jobs ouder dan ?days= (default 30).
     */
    public function purge(): Response
    {
        if (!$this->authorize()) {
            return $this->authError();
        }

        $days    = (int) ($this->getRequest()->getQuery('days') ?? 30);
        $deleted = JobQueue::purge($days);

        return $this->success([
            'deleted' => $deleted,
            'message' => "{$deleted} afgeronde jobs verwijderd (ouder dan {$days} dagen).",
        ]);
    }
}
