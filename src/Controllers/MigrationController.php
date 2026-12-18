<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\MigrationRunner;

/**
 * MigrationController — admin-only API voor database-migrations.
 *
 * Routes (admin only):
 *   GET  /api/v1/migrations/status     — Toon applied/pending migrations
 *   POST /api/v1/migrations/run        — Voer pending migrations uit
 *   POST /api/v1/migrations/mark-all   — Markeer alle bestanden als applied (bootstrap)
 */
class MigrationController extends Controller
{
    private MigrationRunner $runner;

    public function __construct()
    {
        parent::__construct();
        $this->runner = new MigrationRunner();
    }

    /**
     * GET /api/v1/migrations/status
     * Vereist: admin
     */
    public function status(): void
    {
        $this->requireRole('admin');

        $status = $this->runner->status();

        $this->success([
            'applied_count' => count($status['applied']),
            'pending_count' => count($status['pending']),
            'applied'       => $status['applied'],
            'pending'       => $status['pending'],
        ]);
    }

    /**
     * POST /api/v1/migrations/run
     * Vereist: admin
     *
     * Response bevat welke migrations zijn toegepast of mislukt.
     */
    public function run(): void
    {
        $this->requireRole('admin');

        $results = $this->runner->runPending();

        $hasErrors = !empty($results['errors']);

        $data = [
            'applied'  => $results['applied'],
            'skipped'  => $results['skipped'],
            'errors'   => $results['errors'],
        ];

        if ($hasErrors) {
            $this->error(
                'MIGRATION_FAILED',
                'Een of meer migrations zijn mislukt — verdere migrations gepauzeerd',
                $data,
                500
            );
        } else {
            $this->success($data);
        }
    }

    /**
     * POST /api/v1/migrations/mark-all
     * Vereist: admin
     *
     * Markeert alle bestaande migratiebestanden als applied zonder ze uit te voeren.
     * Nuttig voor bootstrapping van bestaande installaties.
     */
    public function markAll(): void
    {
        $this->requireRole('admin');

        $dir   = dirname(__DIR__, 2) . '/database';
        $files = glob($dir . '/migration_*.sql') ?: [];
        sort($files);

        $marked = [];
        foreach ($files as $file) {
            $filename = basename($file);
            $this->runner->markApplied($filename);
            $marked[] = $filename;
        }

        $this->success([
            'marked_count' => count($marked),
            'files'        => $marked,
        ]);
    }
}
