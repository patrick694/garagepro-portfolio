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
 *
 * Achter een feature flag (externe audit): dit endpoint start een
 * extern Python-script dat direct in de database schrijft, dus in
 * productie/demo staat het default UIT en moet de operator het
 * expliciet aanzetten met LEGACY_IMPORT_ENABLED=true (naast
 * LEGACY_IMPORT_SCRIPT). In development/testing staat het default
 * aan zodat de bestaande lokale flow niet breekt. Een expliciete
 * LEGACY_IMPORT_ENABLED wint altijd van de default. Verwijderen
 * was de andere optie; de flag is minst brekend omdat de import
 * voor bestaande installaties een echte migratieroute kan zijn.
 */
class ImportLegacyController extends Controller
{
    /**
     * Pure flag-beslissing (testbaar). Fail-closed whitelist zoals
     * BootGuard: alleen development/testing krijgt de default aan;
     * productie, demo en onbekende APP_ENV default uit.
     *
     * @param array<string, mixed> $env
     */
    public static function enabled(array $env): bool
    {
        $flag = strtolower(trim((string) ($env['LEGACY_IMPORT_ENABLED'] ?? '')));
        if ($flag !== '') {
            return in_array($flag, ['1', 'true', 'yes', 'on'], true);
        }
        return in_array(
            \GaragePro\Config\BootGuard::normalizedEnv($env),
            ['development', 'testing'],
            true
        );
    }

    /**
     * Legacy Excel-import is opt-in: zet LEGACY_IMPORT_SCRIPT naar
     * een bestaand script. Zonder configuratie eerlijk 501.
     */
    private static function legacyScript(): ?string
    {
        $script = getenv('LEGACY_IMPORT_SCRIPT');
        if ($script === false || $script === '') {
            $script = (string) ($_ENV['LEGACY_IMPORT_SCRIPT'] ?? '');
        }
        return $script !== '' && is_file($script) ? $script : null;
    }

    /**
     * POST /api/v1/import/legacy-invoices
     * Import facturen uit LEGACY Excel.
     * Body: { "execute": false }  → preview
     *       { "execute": true }   → uitvoeren
     */
    public function legacyInvoices(): Response
    {
        \GaragePro\Config\DemoMode::assertNotDemo('Import');
        return $this->runLegacyScript('invoices');
    }

    /**
     * POST /api/v1/import/legacy-incoming
     * Import inkomende leveranciersfacturen uit LEGACY Excel.
     * Body: { "execute": false|true }
     */
    public function legacyIncoming(): Response
    {
        \GaragePro\Config\DemoMode::assertNotDemo('Import');
        return $this->runLegacyScript('incoming');
    }

    /**
     * Voer legacy_import.py uit voor het opgegeven type (invoices|incoming).
     */
    private function runLegacyScript(string $type): Response
    {
        try {
            if (!self::enabled(\GaragePro\Config\Config::env())) {
                return $this->error(
                    'Legacy Excel-import is uitgeschakeld '
                    . '(zet LEGACY_IMPORT_ENABLED=true om ze bewust aan te zetten)',
                    'FEATURE_DISABLED',
                    [],
                    403
                );
            }
            $this->requirePermission('invoice', 'update');
            $data = $this->getRequest()->getJson();
            if ($unknownError = $this->unknownFieldsError($data, ['execute'])) {
                return $unknownError;
            }
            if (array_key_exists('execute', $data) && !is_bool($data['execute'])) {
                return $this->error('execute moet true of false zijn', 'VALIDATION_ERROR', [], 422);
            }
            $execute = $data['execute'] ?? false;

            $legacyScript = self::legacyScript();
            if ($legacyScript === null) {
                return $this->error(
                    'Legacy Excel-import is niet geconfigureerd '
                    . '(zet LEGACY_IMPORT_SCRIPT)',
                    'NOT_IMPLEMENTED',
                    [],
                    501
                );
            }

            $mode        = $execute ? 'execute' : 'preview';
            $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];

            $process = proc_open(
                ['python3', $legacyScript, '--mode', $mode, '--type', $type],
                $descriptors,
                $pipes,
                dirname($legacyScript)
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
