<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\MigrationRunner;
use GaragePro\Core\Response;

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
    public function status(): Response
    {
        $this->requireRole('admin');

        $status = $this->runner->status();

        return $this->success([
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
    public function run(): Response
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
            return $this->error(
                'Een of meer migrations zijn mislukt — verdere migrations gepauzeerd',
                'MIGRATION_FAILED',
                $data,
                500
            );
        } else {
            return $this->success($data);
        }
    }

    /**
     * POST /api/v1/migrations/mark-all
     * Vereist: admin
     *
     * Markeert alle bestaande migratiebestanden als applied zonder ze uit te voeren.
     * Nuttig voor bootstrapping van bestaande installaties.
     */
    public function markAll(): Response
    {
        $this->requireRole('admin');

        $dir   = dirname(__DIR__, 2) . '/database';
        $files = glob($dir . '/migration_*.sql') ?: [];
        $files = MigrationRunner::sortMigrationFiles($files);

        $marked = [];
        foreach ($files as $file) {
            $filename = basename($file);
            $this->runner->markApplied($filename);
            $marked[] = $filename;
        }

        return $this->success([
            'marked_count' => count($marked),
            'files'        => $marked,
        ]);
    }
}
