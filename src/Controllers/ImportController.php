<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\Response;
use GaragePro\Services\ImportParserService;

/**
 * ImportController — Upload en parse facturen (PDF/XML/HTML).
 *
 * Brede upload entry-point en single-file parser.
 * LEGACY-specifieke imports: ImportLegacyController
 * Incoming directory beheer: ImportIncomingController
 */
class ImportController extends Controller
{
    private function uploadDir(): string
    {
        return dirname(__DIR__, 2) . '/uploads/invoices';
    }
    // Legacy incoming-map: opt-in via IMPORT_INCOMING_DIR,
    // anders eerlijk 501 (zie ImportIncomingController).
    private const MAX_UPLOAD_SIZE = 20 * 1024 * 1024;

    private ImportParserService $parser;

    public function __construct(?\GaragePro\Core\Request $request = null)
    {
        parent::__construct($request);
        $this->parser = new ImportParserService();
    }

    /**
     * POST /api/v1/import/upload
     * Upload een PDF of XML factuur, parse en geef geëxtraheerde data terug.
     */
    public function upload(): Response
    {
        \GaragePro\Config\DemoMode::assertNotDemo('Import');
        try {
            $this->requirePermission('invoice', 'store');

            // Strikte multipart-velden: alleen het file-veld, geen extra
            // POST-velden die stil genegeerd zouden worden.
            if ($unknownError = $this->unknownFieldsError($_POST, [])) {
                return $unknownError;
            }
            if ($unknownError = $this->unknownFieldsError($_FILES, ['file'])) {
                return $unknownError;
            }

            if (empty($_FILES['file'])) {
                return $this->error('Geen bestand geüpload', 'VALIDATION_ERROR', [], 422);
            }

            $file = $_FILES['file'];
            if (
                !is_array($file)
                || !is_string($file['name'] ?? null)
                || !is_string($file['tmp_name'] ?? null)
                || !is_int($file['error'] ?? null)
                || !is_int($file['size'] ?? null)
            ) {
                return $this->error('Ongeldige upload', 'VALIDATION_ERROR', [], 422);
            }
            if ($file['error'] !== UPLOAD_ERR_OK) {
                return $this->error('Upload fout: code ' . $file['error'], 'UPLOAD_ERROR', [], 422);
            }
            if ($file['size'] <= 0) {
                return $this->error('Bestand is leeg', 'VALIDATION_ERROR', [], 422);
            }
            if ($file['size'] > self::MAX_UPLOAD_SIZE) {
                return $this->error('Bestand te groot (max 20 MB)', 'FILE_TOO_LARGE', [], 413);
            }
            if (!is_uploaded_file($file['tmp_name'])) {
                return $this->error('Ongeldige upload', 'VALIDATION_ERROR', [], 422);
            }

            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $allowedExts = ['pdf', 'xml'];
            if (!in_array($ext, $allowedExts, true)) {
                return $this->error('Ongeldig bestandstype. Toegestaan: ' . implode(', ', $allowedExts), 'VALIDATION_ERROR', [], 422);
            }

            $finfo    = finfo_open(FILEINFO_MIME_TYPE);
            $mimeType = $finfo !== false ? finfo_file($finfo, $file['tmp_name']) : false;
            // Geen finfo_close(): deprecated in PHP 8.5.

            // Extensie en MIME moeten bij elkaar passen (geen HTML als .pdf)
            $allowedMimeByExt = [
                'pdf' => ['application/pdf'],
                'xml' => ['text/xml', 'application/xml', 'text/plain'],
            ];

            if (!is_string($mimeType) || !in_array($mimeType, $allowedMimeByExt[$ext], true)) {
                $this->getLogger()->warning('Ongeldig MIME type', ['file' => $file['name'], 'mime' => $mimeType]);
                return $this->error('Bestand heeft ongeldig formaat', 'VALIDATION_ERROR', [], 422);
            }

            if (!is_dir($this->uploadDir())) {
                mkdir($this->uploadDir(), 0775, true);
            }
            // Onvoorspelbare naam, alleen veilige extensie behouden
            $filename = date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
            $destPath = $this->uploadDir() . '/' . $filename;

            if (!move_uploaded_file($file['tmp_name'], $destPath)) {
                return $this->error('Kan bestand niet opslaan', 'UPLOAD_ERROR', [], 500);
            }

            $parsed = $this->parser->parseByExtension($destPath, $ext);
            $parsed['file']          = $filename;
            $parsed['original_name'] = $file['name'];
            $parsed['suggestions']   = $this->parser->findSuggestions($parsed);

            return $this->success($parsed);
        } catch (\Throwable $e) {
            return $this->handleInternalError('Import upload error', $e);
        }
    }

    /**
     * POST /api/v1/import/parse-file
     * Parse een bestaand bestand uit de incoming backup folder.
     * Body: { "filename": "047533.pdf" }
     */
    public function parseFile(): Response
    {
        \GaragePro\Config\DemoMode::assertNotDemo('Import');
        try {
            $this->requirePermission('invoice', 'store');
            $data = $this->getRequest()->getJson();
            if ($unknownError = $this->unknownFieldsError($data, ['filename'])) {
                return $unknownError;
            }
            $filename = $data['filename'] ?? '';

            if (!is_string($filename) || $filename === '') {
                return $this->error('filename is verplicht', 'VALIDATION_ERROR', [], 422);
            }
            if (!in_array(strtolower(pathinfo($filename, PATHINFO_EXTENSION)), ['pdf', 'xml', 'html', 'htm'], true)) {
                return $this->error('Ongeldig bestandstype', 'VALIDATION_ERROR', [], 422);
            }

            $filename = basename($filename);
            if ($filename !== $data['filename'] || str_contains($filename, '..') || str_contains($filename, '/')) {
                $this->getLogger()->warning('Path traversal poging', ['filename' => $data['filename']]);
                return $this->error('Ongeldige bestandsnaam', 'VALIDATION_ERROR', [], 422);
            }

            $incomingDir = getenv('IMPORT_INCOMING_DIR');
            if ($incomingDir === false || $incomingDir === '') {
                $incomingDir = (string) ($_ENV['IMPORT_INCOMING_DIR'] ?? '');
            }
            if ($incomingDir === '' || !is_dir($incomingDir)) {
                return $this->error(
                    'Legacy incoming-import is niet geconfigureerd '
                    . '(zet IMPORT_INCOMING_DIR); gebruik import/upload',
                    'NOT_IMPLEMENTED',
                    [],
                    501
                );
            }
            $path = null;
            $dirs = [rtrim($incomingDir, '/')];
            foreach (scandir($incomingDir) ?: [] as $entry) {
                if ($entry !== '.' && $entry !== '..' && is_dir($incomingDir . '/' . $entry)) {
                    $dirs[] = rtrim($incomingDir, '/') . '/' . $entry;
                }
            }
            foreach ($dirs as $dir) {
                $candidate = $dir . '/' . $filename;
                if (file_exists($candidate)) {
                    $path = $candidate;
                    break;
                }
            }

            if (!$path) {
                return $this->notFound('Bestand niet gevonden: ' . $filename);
            }

            $ext    = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
            $parsed = $this->parser->parseByExtension($path, $ext);
            $parsed['file']        = $filename;
            $parsed['suggestions'] = $this->parser->findSuggestions($parsed);

            return $this->success($parsed);
        } catch (\Throwable $e) {
            return $this->handleInternalError('Import parse-file error', $e);
        }
    }
}
