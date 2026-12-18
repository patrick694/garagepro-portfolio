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
    private const INCOMING_DIR   = '/path/to/data legacy/incoming';
    private const INCOMING_SUBDIRS = [
        'incoming-export-1771272922',
        'incoming-export-1771273068',
        'incoming-export-1771273120',
        'incoming-export-1771273157',
    ];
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
        try {
            $this->requirePermission('invoice', 'store');

            if (empty($_FILES['file'])) {
                return $this->error('Geen bestand geüpload', 'VALIDATION_ERROR', [], 400);
            }

            $file = $_FILES['file'];
            if ($file['error'] !== UPLOAD_ERR_OK) {
                return $this->error('Upload fout: code ' . $file['error'], 'UPLOAD_ERROR', [], 400);
            }
            if ($file['size'] > self::MAX_UPLOAD_SIZE) {
                return $this->error('Bestand te groot (max 20 MB)', 'VALIDATION_ERROR', [], 400);
            }

            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $allowedExts = ['pdf', 'xml'];
            if (!in_array($ext, $allowedExts)) {
                return $this->error('Ongeldig bestandstype. Toegestaan: ' . implode(', ', $allowedExts), 'VALIDATION_ERROR', [], 400);
            }

            $finfo    = finfo_open(FILEINFO_MIME_TYPE);
            $mimeType = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);

            $allowedMimeTypes = [
                'application/pdf', 'text/xml', 'application/xml',
                'text/html', 'application/xhtml+xml',
            ];

            if (!in_array($mimeType, $allowedMimeTypes, true)) {
                $this->getLogger()->warning('Ongeldig MIME type', ['file' => $file['name'], 'mime' => $mimeType]);
                return $this->error('Bestand heeft ongeldig formaat (MIME: ' . $mimeType . ')', 'VALIDATION_ERROR', [], 400);
            }

            $filename = date('Ymd_His') . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $file['name']);
            $destPath = $this->uploadDir() . '/' . $filename;

            if (!move_uploaded_file($file['tmp_name'], $destPath)) {
                return $this->error('Kan bestand niet opslaan', 'UPLOAD_ERROR', [], 500);
            }

            $parsed = $this->parser->parseByExtension($destPath, $ext);
            $parsed['file']          = $filename;
            $parsed['original_name'] = $file['name'];
            $parsed['suggestions']   = $this->parser->findSuggestions($parsed);

            return $this->success($parsed);
        } catch (\Exception $e) {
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
        try {
            $this->requirePermission('invoice', 'store');
            $data     = $this->getRequest()->getJson();
            $filename = $data['filename'] ?? '';

            if (empty($filename)) {
                return $this->error('filename is verplicht', 'VALIDATION_ERROR', [], 400);
            }

            $filename = basename($filename);
            if ($filename !== $data['filename'] || str_contains($filename, '..') || str_contains($filename, '/')) {
                $this->getLogger()->warning('Path traversal poging', ['filename' => $data['filename']]);
                return $this->error('Ongeldige bestandsnaam', 'VALIDATION_ERROR', [], 400);
            }

            $path = null;
            foreach (self::INCOMING_SUBDIRS as $subdir) {
                $candidate = self::INCOMING_DIR . '/' . $subdir . '/' . $filename;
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
        } catch (\Exception $e) {
            $this->getLogger()->error('Import parse-file error', ['error' => $e->getMessage()]);
            return $this->error('Parse fout', 'IMPORT_ERROR', [], 500);
        }
    }
}
