<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\Database;
use GaragePro\Core\Response;
use GaragePro\Services\CodaService;

/**
 * CodaController — CODA Bankimport API Endpoints
 *
 * Belgisch CODA (Coded Statement of Account) bankafschriften import.
 * Conform Belgische boekhoudwetgeving (Wetboek Economisch Recht).
 */
class CodaController extends Controller
{
    private CodaService $service;

    public function __construct(?\GaragePro\Core\Request $request = null)
    {
        parent::__construct($request);
        $this->service = new CodaService();
    }

    // ═══ INSTELLINGEN ═══════════════════════════════════════════════════

    /** GET /api/v1/coda/export — kasboek-export als CSV (puntkomma). */
    public function export(): Response
    {
        $this->requirePermission('coda', 'export');
        $rows = Database::fetchAll(
            "SELECT date, type, amount, description, category, reference, payment_method
             FROM cashbook_entries WHERE deleted_at IS NULL ORDER BY date ASC, id ASC"
        );
        $out = "datum;type;bedrag;omschrijving;categorie;referentie;betaalmethode\n";
        foreach ($rows as $r) {
            $cells = array_map(
                static fn ($v) => '"' . str_replace('"', '""', (string)($v ?? '')) . '"',
                [$r['date'], $r['type'], $r['amount'], $r['description'], $r['category'], $r['reference'], $r['payment_method']]
            );
            $out .= implode(';', $cells) . "\n";
        }
        $response = new Response($out);
        $response->setHeader('Content-Type', 'text/csv; charset=utf-8');
        $response->setHeader('Content-Disposition', 'attachment; filename="kasboek_export.csv"');
        return $response;
    }

    public function getSettings(): Response
    {
        $this->requirePermission('coda', 'getSettings');
        try {
            return $this->success($this->service->getSettings());
        } catch (\TypeError $e) {
            return $this->error('Ongeldige invoer: verkeerd type', 'VALIDATION_ERROR', [], 422);
        } catch (\Throwable $e) {
            $this->logger->error('CODA getSettings error', ['error' => $e->getMessage()]);
            return $this->error('Instellingen ophalen mislukt', 'CODA_ERROR', [], 500);
        }
    }

    public function updateSettings(): Response
    {
        $this->requirePermission('coda', 'updateSettings');
        try {
            $data = $this->request->getJson();
            if (
                $unknownError = $this->unknownFieldsError(
                    $data,
                    \GaragePro\Services\CodaService::SETTINGS_FIELDS
                )
            ) {
                return $unknownError;
            }
            return $this->success($this->service->updateSettings($data));
        } catch (\TypeError $e) {
            return $this->error('Ongeldige invoer: verkeerd type', 'VALIDATION_ERROR', [], 422);
        } catch (\Throwable $e) {
            $this->logger->error('CODA updateSettings error', ['error' => $e->getMessage()]);
            return $this->error('Instellingen bijwerken mislukt', 'CODA_ERROR', [], 500);
        }
    }

    // ═══ BESTANDENBEHEER ════════════════════════════════════════════════

    /**
     * POST /api/v1/coda/import — Importeer een CODA bestand
     * Accepteert multipart/form-data (file) of JSON (content + filename)
     */
    public function import(): Response
    {
        $auth = $this->requirePermission('coda', 'import');

        try {
            $content = '';
            $filename = 'upload.cod';

            if (!empty($_FILES['file'])) {
                if ($unknownError = $this->unknownFieldsError($_POST, [])) {
                    return $unknownError;
                }
                if ($unknownError = $this->unknownFieldsError($_FILES, ['file'])) {
                    return $unknownError;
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
                if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
                    return $this->error('Bestandsupload mislukt', 'UPLOAD_ERROR', [], 422);
                }

                if ($file['size'] <= 0) {
                    return $this->error('Bestand is leeg', 'VALIDATION_ERROR', [], 422);
                }
                if ($file['size'] > 10 * 1024 * 1024) {
                    return $this->error('Bestand te groot. Maximum 10MB.', 'FILE_TOO_LARGE', [], 413);
                }

                $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                if (!in_array($ext, ['cod', 'coda', 'txt', 'csv'], true)) {
                    return $this->error(
                        'Ongeldig bestandstype. Gebruik .cod, .coda of .txt bestanden.',
                        'INVALID_FILE_TYPE',
                        [],
                        422
                    );
                }

                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mime = $finfo !== false ? finfo_file($finfo, $file['tmp_name']) : false;
                if ($finfo !== false) {
                    finfo_close($finfo);
                }
                if (!is_string($mime) || !str_starts_with($mime, 'text/')) {
                    return $this->error('Bestand is geen tekstbestand', 'INVALID_FILE_TYPE', [], 422);
                }

                $content = (string) file_get_contents($file['tmp_name']);
                $filename = basename($file['name']);
            } else {
                $data = $this->request->getJson();
                if ($unknownError = $this->unknownFieldsError($data, ['content', 'filename'])) {
                    return $unknownError;
                }
                $content = $data['content'] ?? '';
                $filename = $data['filename'] ?? 'upload.cod';
                if (!is_string($content) || !is_string($filename)) {
                    return $this->error('content/filename moet tekst zijn', 'VALIDATION_ERROR', [], 422);
                }
                if (strlen($content) > 10 * 1024 * 1024) {
                    return $this->error('Bestand te groot. Maximum 10MB.', 'FILE_TOO_LARGE', [], 413);
                }
                $filename = basename($filename);
                $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                if (!in_array($ext, ['cod', 'coda', 'txt', 'csv'], true)) {
                    return $this->error('Ongeldig bestandstype', 'INVALID_FILE_TYPE', [], 422);
                }
            }

            if (empty($content)) {
                return $this->error('Geen CODA bestandsinhoud ontvangen', 'EMPTY_FILE', [], 422);
            }

            $userId = (int) ($auth['user_id'] ?? 0);
            $result = $this->service->importFile($content, $filename, $userId);

            return $this->success($result, 201);
        } catch (\InvalidArgumentException $e) {
            return $this->error('Ongeldig CODA bestand', 'INVALID_CODA', [], 422);
        } catch (\RuntimeException $e) {
            $this->logger->error('CODA import runtime error', ['error' => $e->getMessage()]);
            return $this->error('Import conflict', 'IMPORT_ERROR', [], 409);
        } catch (\TypeError $e) {
            return $this->error('Ongeldige invoer: verkeerd type', 'VALIDATION_ERROR', [], 422);
        } catch (\Throwable $e) {
            $this->logger->error('CODA import error', ['error' => $e->getMessage()]);
            return $this->error('Import mislukt', 'CODA_ERROR', [], 500);
        }
    }

    public function files(): Response
    {
        $this->requirePermission('coda', 'index');
        try {
            $page = min(max(1, (int) ($this->request->getQuery('page') ?? 1)), 1000000);
            $perPage = min(max(1, (int) ($this->request->getQuery('per_page') ?? 20)), 100);
            return $this->success($this->service->getFiles($page, $perPage));
        } catch (\TypeError $e) {
            return $this->error('Ongeldige invoer: verkeerd type', 'VALIDATION_ERROR', [], 422);
        } catch (\Throwable $e) {
            $this->logger->error('CODA files error', ['error' => $e->getMessage()]);
            return $this->error('Bestanden ophalen mislukt', 'CODA_ERROR', [], 500);
        }
    }

    public function fileDetail(): Response
    {
        $this->requirePermission('coda', 'index');
        try {
            $id = (int) $this->request->getParam('id');
            $detail = $this->service->getFileDetail($id);
            if (!$detail) {
                return $this->notFound('CODA bestand niet gevonden');
            }
            return $this->success($detail);
        } catch (\TypeError $e) {
            return $this->error('Ongeldige invoer: verkeerd type', 'VALIDATION_ERROR', [], 422);
        } catch (\Throwable $e) {
            $this->logger->error('CODA fileDetail error', ['error' => $e->getMessage()]);
            return $this->error('Bestand ophalen mislukt', 'CODA_ERROR', [], 500);
        }
    }

    public function downloadFile(): Response
    {
        $this->requirePermission('coda', 'download');
        try {
            $id = (int) $this->request->getParam('id');
            $file = $this->service->getOriginalFile($id);
            if (!$file) {
                return $this->notFound('CODA bestand niet gevonden');
            }

            // Via Response i.p.v. echo+exit: zo blijven security- en
            // no-store-headers staan en kan een bestandsnaam met
            // quotes/CRLF geen headers injecteren.
            $safeName = preg_replace(
                '/[^A-Za-z0-9._-]/',
                '_',
                basename((string) $file['filename'])
            ) ?: 'coda-bestand.cod';
            $response = new \GaragePro\Core\Response();
            return $response
                ->setHeader('Content-Type', 'text/plain; charset=utf-8')
                ->setHeader('Content-Disposition', 'attachment; filename="' . $safeName . '"')
                ->setHeader('Content-Length', (string) strlen((string) $file['original_content']))
                ->setHeader('Cache-Control', 'no-store')
                ->setData((string) $file['original_content']);
        } catch (\TypeError $e) {
            return $this->error('Ongeldige invoer: verkeerd type', 'VALIDATION_ERROR', [], 422);
        } catch (\Throwable $e) {
            $this->logger->error('CODA download error', ['error' => $e->getMessage()]);
            return $this->error('Download mislukt', 'CODA_ERROR', [], 500);
        }
    }

    public function deleteFile(): Response
    {
        $this->requirePermission('coda', 'deleteFile');
        try {
            $id = (int) $this->request->getParam('id');
            $this->service->deleteFile($id);
            return $this->success(['message' => 'CODA bestand verwijderd', 'id' => $id]);
        } catch (\RuntimeException $e) {
            return $this->notFound('Bestand niet gevonden');
        } catch (\TypeError $e) {
            return $this->error('Ongeldige invoer: verkeerd type', 'VALIDATION_ERROR', [], 422);
        } catch (\Throwable $e) {
            $this->logger->error('CODA deleteFile error', ['error' => $e->getMessage()]);
            return $this->error('Verwijderen mislukt', 'CODA_ERROR', [], 500);
        }
    }

    // ═══ TRANSACTIES ════════════════════════════════════════════════════

    public function transactions(): Response
    {
        $this->requirePermission('coda', 'index');
        try {
            $filters = array_filter([
                'date_from'  => $this->request->getQuery('date_from'),
                'date_to'    => $this->request->getQuery('date_to'),
                'reconciled' => $this->request->getQuery('reconciled'),
                'match_type' => $this->request->getQuery('match_type'),
                'search'     => $this->request->getQuery('search'),
                'min_amount' => $this->request->getQuery('min_amount'),
                'max_amount' => $this->request->getQuery('max_amount'),
            ], fn($v) => $v !== null && $v !== '');

            $page = min(max(1, (int) ($this->request->getQuery('page') ?? 1)), 1000000);
            $perPage = min(max(1, (int) ($this->request->getQuery('per_page') ?? 50)), 100);

            return $this->success($this->service->searchTransactions($filters, $page, $perPage));
        } catch (\TypeError $e) {
            return $this->error('Ongeldige invoer: verkeerd type', 'VALIDATION_ERROR', [], 422);
        } catch (\Throwable $e) {
            $this->logger->error('CODA transactions error', ['error' => $e->getMessage()]);
            return $this->error('Transacties ophalen mislukt', 'CODA_ERROR', [], 500);
        }
    }

    public function statementTransactions(): Response
    {
        $this->requirePermission('coda', 'index');
        try {
            $stmtId = (int) $this->request->getParam('id');
            $page = min(max(1, (int) ($this->request->getQuery('page') ?? 1)), 1000000);
            $perPage = min(max(1, (int) ($this->request->getQuery('per_page') ?? 50)), 100);
            return $this->success($this->service->getTransactions($stmtId, $page, $perPage));
        } catch (\TypeError $e) {
            return $this->error('Ongeldige invoer: verkeerd type', 'VALIDATION_ERROR', [], 422);
        } catch (\Throwable $e) {
            $this->logger->error('CODA statementTransactions error', ['error' => $e->getMessage()]);
            return $this->error('Transacties ophalen mislukt', 'CODA_ERROR', [], 500);
        }
    }

    public function unreconciled(): Response
    {
        $this->requirePermission('coda', 'index');
        try {
            return $this->success($this->service->getUnreconciled());
        } catch (\TypeError $e) {
            return $this->error('Ongeldige invoer: verkeerd type', 'VALIDATION_ERROR', [], 422);
        } catch (\Throwable $e) {
            $this->logger->error('CODA unreconciled error', ['error' => $e->getMessage()]);
            return $this->error('Ophalen mislukt', 'CODA_ERROR', [], 500);
        }
    }

    // ═══ MATCHING & RECONCILIATIE ═══════════════════════════════════════

    public function match(): Response
    {
        $auth = $this->requirePermission('coda', 'match');
        try {
            $txId = (int) $this->request->getParam('id');
            $data = $this->request->getJson();
            if (empty($data['invoice_id'])) {
                return $this->error('invoice_id is verplicht', 'VALIDATION_ERROR', [], 422);
            }
            $userId = (int) ($auth['user_id'] ?? 0);
            return $this->success($this->service->manualMatch($txId, (int) $data['invoice_id'], $userId));
        } catch (\RuntimeException $e) {
            return $this->error('Match niet gevonden', 'MATCH_ERROR', [], 404);
        } catch (\TypeError $e) {
            return $this->error('Ongeldige invoer: verkeerd type', 'VALIDATION_ERROR', [], 422);
        } catch (\Throwable $e) {
            $this->logger->error('CODA match error', ['error' => $e->getMessage()]);
            return $this->error('Matching mislukt', 'CODA_ERROR', [], 500);
        }
    }

    public function unmatch(): Response
    {
        $this->requirePermission('coda', 'match');
        try {
            $txId = (int) $this->request->getParam('id');
            $this->service->unmatch($txId);
            return $this->success(['message' => 'Matching verwijderd', 'transaction_id' => $txId]);
        } catch (\TypeError $e) {
            return $this->error('Ongeldige invoer: verkeerd type', 'VALIDATION_ERROR', [], 422);
        } catch (\Throwable $e) {
            $this->logger->error('CODA unmatch error', ['error' => $e->getMessage()]);
            return $this->error('Unmatch mislukt', 'CODA_ERROR', [], 500);
        }
    }

    public function reconcile(): Response
    {
        $auth = $this->requirePermission('coda', 'reconcile');
        try {
            $txId = (int) $this->request->getParam('id');
            $userId = (int) ($auth['user_id'] ?? 0);
            $this->service->reconcileTransaction($txId, $userId);
            return $this->success(['message' => 'Transactie afgestemd', 'transaction_id' => $txId]);
        } catch (\TypeError $e) {
            return $this->error('Ongeldige invoer: verkeerd type', 'VALIDATION_ERROR', [], 422);
        } catch (\Throwable $e) {
            $this->logger->error('CODA reconcile error', ['error' => $e->getMessage()]);
            return $this->error('Afstemming mislukt', 'CODA_ERROR', [], 500);
        }
    }

    public function unreconcile(): Response
    {
        $this->requirePermission('coda', 'reconcile');
        try {
            $txId = (int) $this->request->getParam('id');
            $this->service->unreconcileTransaction($txId);
            return $this->success(['message' => 'Afstemming ongedaan gemaakt', 'transaction_id' => $txId]);
        } catch (\TypeError $e) {
            return $this->error('Ongeldige invoer: verkeerd type', 'VALIDATION_ERROR', [], 422);
        } catch (\Throwable $e) {
            $this->logger->error('CODA unreconcile error', ['error' => $e->getMessage()]);
            return $this->error('Ongedaan maken mislukt', 'CODA_ERROR', [], 500);
        }
    }

    // ═══ STATISTIEKEN ══════════════════════════════════════════════════

    public function stats(): Response
    {
        $this->requirePermission('coda', 'index');
        try {
            return $this->success($this->service->getStats());
        } catch (\TypeError $e) {
            return $this->error('Ongeldige invoer: verkeerd type', 'VALIDATION_ERROR', [], 422);
        } catch (\Throwable $e) {
            $this->logger->error('CODA stats error', ['error' => $e->getMessage()]);
            return $this->error('Statistieken ophalen mislukt', 'CODA_ERROR', [], 500);
        }
    }
}
