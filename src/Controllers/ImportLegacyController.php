<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\Response;

/**
 * ImportLegacyController — LEGACY Excel import via Python script.
 *
 * Wraps de legacy_import.py helper voor factuur- en inkomende-factuur-imports.
 * Ondersteunt preview (dry-run) en execute modus.
 */
class ImportLegacyController extends Controller
{
    private const LEGACY_SCRIPT = '/var/www/garagepro/tools/legacy_import.py';

    /**
     * POST /api/v1/import/legacy-invoices
     * Import facturen uit LEGACY Excel.
     * Body: { "execute": false }  → preview
     *       { "execute": true }   → uitvoeren
     */
    public function legacyInvoices(): Response
    {
        return $this->runLegacyScript('invoices');
    }

    /**
     * POST /api/v1/import/legacy-incoming
     * Import inkomende leveranciersfacturen uit LEGACY Excel.
     * Body: { "execute": false|true }
     */
    public function legacyIncoming(): Response
    {
        return $this->runLegacyScript('incoming');
    }

    /**
     * Voer legacy_import.py uit voor het opgegeven type (invoices|incoming).
     */
    private function runLegacyScript(string $type): Response
    {
        try {
            $this->requirePermission('invoice', 'update');
            $data = $this->getRequest()->getJson();
            if ($unknownError = $this->unknownFieldsError($data, ['execute'])) {
                return $unknownError;
            }
            if (array_key_exists('execute', $data) && !is_bool($data['execute'])) {
                return $this->error('execute moet true of false zijn', 'VALIDATION_ERROR', [], 422);
            }
            $execute = $data['execute'] ?? false;

            if (!file_exists(self::LEGACY_SCRIPT)) {
                return $this->error('Import script niet gevonden', 'INTERNAL_ERROR', [], 500);
            }

            $mode        = $execute ? 'execute' : 'preview';
            $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];

            $process = proc_open(
                ['python3', self::LEGACY_SCRIPT, '--mode', $mode, '--type', $type],
                $descriptors,
                $pipes,
                dirname(self::LEGACY_SCRIPT)
            );

            if (!is_resource($process)) {
                return $this->error('Kan import script niet starten', 'INTERNAL_ERROR', [], 500);
            }

            fclose($pipes[0]);
            $output   = stream_get_contents($pipes[1]);
            $error    = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $exitCode = proc_close($process);

            $result = json_decode($output ?: '{}', true);

            if (!$result || $exitCode !== 0) {
                $this->getLogger()->error('LEGACY import script fout', [
                    'type'      => $type,
                    'exit_code' => $exitCode,
                    'output'    => substr($output, 0, 500),
                    'error'     => $error,
                ]);
                return $this->error('Import script fout', 'IMPORT_ERROR', [], 500);
            }

            return $this->success($result);
        } catch (
            \GaragePro\Exceptions\AuthorizationException
            | \GaragePro\Exceptions\AuthenticationException $e
        ) {
            throw $e;
        } catch (\Exception $e) {
            $this->getLogger()->error('LEGACY import uitzondering', ['type' => $type, 'error' => $e->getMessage()]);
            return $this->error('Import fout', 'IMPORT_ERROR', [], 500);
        }
    }
}
