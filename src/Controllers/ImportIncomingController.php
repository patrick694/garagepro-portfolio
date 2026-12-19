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
    /**
     * Legacy incoming-map is opt-in via IMPORT_INCOMING_DIR
     * (container-env wint van .env). Zonder configuratie geven
     * deze endpoints eerlijk 501 i.p.v. een 404 op een hardcoded
     * pad dat nergens bestaat. Subdirs: alle submappen van de
     * incoming-map plus de map zelf.
     */
    private static function incomingDir(): ?string
    {
        $dir = getenv('IMPORT_INCOMING_DIR');
        if ($dir === false || $dir === '') {
            $dir = (string) ($_ENV['IMPORT_INCOMING_DIR'] ?? '');
        }
        return $dir !== '' && is_dir($dir) ? rtrim($dir, '/') : null;
    }

    /** @return string[] */
    private static function incomingSubdirs(string $base): array
    {
        $dirs = [$base];
        foreach (scandir($base) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..' && is_dir($base . '/' . $entry)) {
                $dirs[] = $base . '/' . $entry;
            }
        }
        return $dirs;
    }

    private function notConfigured(): Response
    {
        return $this->error(
            'Legacy incoming-import is niet geconfigureerd '
            . '(zet IMPORT_INCOMING_DIR); gebruik import/upload',
            'NOT_IMPLEMENTED',
            [],
            501
        );
    }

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
        \GaragePro\Config\DemoMode::assertNotDemo('Import');
        try {
            $this->requirePermission('invoice', 'index');
            $typeFilter = $this->getRequest()->getQuery('type', 'all');

            $incomingDir = self::incomingDir();
            if ($incomingDir === null) {
                return $this->notConfigured();
            }
            $files = [];
            foreach (self::incomingSubdirs($incomingDir) as $dir) {
                $subdir = basename($dir);
                foreach (scandir($dir) ?: [] as $f) {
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
                        'modified' => date('Y-m-d H:i:s', (int) filemtime($dir . '/' . $f)),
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
        } catch (\Throwable $e) {
            return $this->handleInternalError('Import incoming error', $e);
        }
    }

    /**
     * GET /api/v1/import/backup-files
     * Lijst van alle LEGACY Excel backup bestanden.
     */
    public function backupFiles(): Response
    {
        \GaragePro\Config\DemoMode::assertNotDemo('Import');
        try {
            $this->requirePermission('invoice', 'index');
            $incomingDir = self::incomingDir();
            if ($incomingDir === null) {
                return $this->notConfigured();
            }
            $backupDir = dirname($incomingDir);
            $files = [];
            foreach (scandir($backupDir) ?: [] as $f) {
                if ($f === '.' || $f === '..' || is_dir($backupDir . '/' . $f)) {
                    continue;
                }
                $files[] = [
                    'filename' => $f,
                    'type'     => strtolower(pathinfo($f, PATHINFO_EXTENSION)),
                    'size'     => filesize($backupDir . '/' . $f),
                ];
            }
            return $this->success($files);
        } catch (\Throwable $e) {
            return $this->handleInternalError('Import incoming error', $e);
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
        \GaragePro\Config\DemoMode::assertNotDemo('Import');
        try {
            $this->requirePermission('invoice', 'store');
            $data = $this->getRequest()->getJson();
            if ($unknownError = $this->unknownFieldsError($data, ['filenames', 'limit', 'type'])) {
                return $unknownError;
            }

            $limitRaw  = $data['limit'] ?? 10;
            $limit     = is_numeric($limitRaw) ? max(1, min(50, (int) $limitRaw)) : 10;
            $filenames = $data['filenames'] ?? [];
            if (!is_array($filenames)) {
                return $this->error('filenames moet een array zijn', 'VALIDATION_ERROR', [], 422);
            }
            foreach ($filenames as $fn) {
                if (!is_string($fn)) {
                    return $this->error('filenames moet tekst bevatten', 'VALIDATION_ERROR', [], 422);
                }
            }

            if (empty($filenames) && !empty($data['type'])) {
                if (!is_string($data['type'])) {
                    return $this->error('type moet tekst zijn', 'VALIDATION_ERROR', [], 422);
                }
                $type = strtolower($data['type']);
                $incomingDir = self::incomingDir();
                if ($incomingDir === null) {
                    return $this->notConfigured();
                }
                foreach (self::incomingSubdirs($incomingDir) as $dir) {
                    foreach (scandir($dir) ?: [] as $f) {
                        if (strtolower(pathinfo($f, PATHINFO_EXTENSION)) === $type) {
                            $filenames[] = $f;
                            if (count($filenames) >= $limit) {
                                break 2;
                            }
                        }
                    }
                }
            }

            $incomingDir = self::incomingDir();
            if ($incomingDir === null) {
                return $this->notConfigured();
            }
            $results = [];
            foreach (array_slice($filenames, 0, $limit) as $filename) {
                $filename = basename($filename);
                $path = null;
                foreach (self::incomingSubdirs($incomingDir) as $dir) {
                    $candidate = $dir . '/' . $filename;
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
                if (!in_array($ext, ['pdf', 'xml', 'html', 'htm'], true)) {
                    $results[] = ['file' => $filename, 'error' => 'Ongeldig bestandstype'];
                    continue;
                }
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
        } catch (\Throwable $e) {
            return $this->handleInternalError('Batch parse error', $e);
        }
    }
}
