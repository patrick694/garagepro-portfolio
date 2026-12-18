<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\Response;
use GaragePro\Services\ImportParserService;

/**
 * ImportIncomingController — Beheer van de incoming backup directory.
 *
 * Lijst bestanden, toon backup en batch-parse meerdere bestanden in één call.
 */
class ImportIncomingController extends Controller
{
    private const BACKUP_DIR     = '/path/to/data legacy';
    private const INCOMING_DIR   = self::BACKUP_DIR . '/incoming';
    private const INCOMING_SUBDIRS = [
        'incoming-export-1771272922',
        'incoming-export-1771273068',
        'incoming-export-1771273120',
        'incoming-export-1771273157',
    ];

    private ImportParserService $parser;

    public function __construct(?\GaragePro\Core\Request $request = null)
    {
        parent::__construct($request);
        $this->parser = new ImportParserService();
    }

    /**
     * GET /api/v1/import/incoming
     * Lijst van alle bestanden in de incoming backup.
     * Query: ?type=pdf|xml|eml|all (default: all)
     */
    public function incoming(): Response
    {
        try {
            $this->requirePermission('invoice', 'index');
            $typeFilter = $this->getRequest()->getQuery('type', 'all');

            if (!is_dir(self::INCOMING_DIR)) {
                return $this->error('Incoming directory niet gevonden', 'NOT_FOUND', [], 404);
            }

            $files = [];
            foreach (self::INCOMING_SUBDIRS as $subdir) {
                $dir = self::INCOMING_DIR . '/' . $subdir;
                if (!is_dir($dir)) {
                    continue;
                }
                foreach (scandir($dir) as $f) {
                    if ($f === '.' || $f === '..' || str_starts_with($f, '_')) {
                        continue;
                    }
                    $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
                    if ($typeFilter !== 'all' && $ext !== $typeFilter) {
                        continue;
                    }
                    $files[] = [
                        'filename' => $f,
                        'type'     => $ext,
                        'size'     => filesize($dir . '/' . $f),
                        'modified' => date('Y-m-d H:i:s', filemtime($dir . '/' . $f)),
                        'subdir'   => $subdir,
                    ];
                }
            }

            usort($files, fn($a, $b) => strcmp($a['filename'], $b['filename']));

            $counts = [];
            foreach ($files as $f) {
                $counts[$f['type']] = ($counts[$f['type']] ?? 0) + 1;
            }

            return $this->success(['files' => $files, 'counts' => $counts, 'total' => count($files)]);
        } catch (\Exception $e) {
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * GET /api/v1/import/backup-files
     * Lijst van alle LEGACY Excel backup bestanden.
     */
    public function backupFiles(): Response
    {
        try {
            $this->requirePermission('invoice', 'index');
            if (!is_dir(self::BACKUP_DIR)) {
                return $this->error('Backup directory niet gevonden', 'NOT_FOUND', [], 404);
            }
            $files = [];
            foreach (scandir(self::BACKUP_DIR) as $f) {
                if ($f === '.' || $f === '..' || is_dir(self::BACKUP_DIR . '/' . $f)) {
                    continue;
                }
                $files[] = [
                    'filename' => $f,
                    'type'     => strtolower(pathinfo($f, PATHINFO_EXTENSION)),
                    'size'     => filesize(self::BACKUP_DIR . '/' . $f),
                ];
            }
            return $this->success($files);
        } catch (\Exception $e) {
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * POST /api/v1/import/batch-parse
     * Parse meerdere bestanden uit de incoming backup tegelijk.
     * Body: { "filenames": ["047533.pdf"], "limit": 10 }
     * Of:   { "type": "pdf", "limit": 10 }
     */
    public function batchParse(): Response
    {
        try {
            $this->requirePermission('invoice', 'store');
            $data = $this->getRequest()->getJson();

            $limit     = min((int)($data['limit'] ?? 10), 50);
            $filenames = $data['filenames'] ?? [];

            if (empty($filenames) && !empty($data['type'])) {
                $type = strtolower($data['type']);
                foreach (self::INCOMING_SUBDIRS as $subdir) {
                    $dir = self::INCOMING_DIR . '/' . $subdir;
                    if (!is_dir($dir)) {
                        continue;
                    }
                    foreach (scandir($dir) as $f) {
                        if (strtolower(pathinfo($f, PATHINFO_EXTENSION)) === $type) {
                            $filenames[] = $f;
                            if (count($filenames) >= $limit) {
                                break 2;
                            }
                        }
                    }
                }
            }

            $results = [];
            foreach (array_slice($filenames, 0, $limit) as $filename) {
                $filename = basename($filename);
                $path = null;
                foreach (self::INCOMING_SUBDIRS as $subdir) {
                    $candidate = self::INCOMING_DIR . '/' . $subdir . '/' . $filename;
                    if (file_exists($candidate)) {
                        $path = $candidate;
                        break;
                    }
                }
                if (!$path) {
                    $results[] = ['file' => $filename, 'error' => 'Niet gevonden'];
                    continue;
                }
                $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                try {
                    $parsed = $this->parser->parseByExtension($path, $ext);
                    $parsed['file']        = $filename;
                    $parsed['suggestions'] = $this->parser->findSuggestions($parsed);
                    $results[] = $parsed;
                } catch (\Exception $e) {
                    $this->getLogger()->error('Import parse error', ['file' => $filename, 'error' => $e->getMessage()]);
                    $results[] = ['file' => $filename, 'error' => 'Verwerken mislukt'];
                }
            }

            return $this->success(['parsed_count' => count($results), 'results' => $results]);
        } catch (\Exception $e) {
            return $this->error('Batch parse fout', 'IMPORT_ERROR', [], 500);
        }
    }
}
