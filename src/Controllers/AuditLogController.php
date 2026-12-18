<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\Database;
use GaragePro\Core\Response;

/**
 * AuditLogController — lees-API over bestaande audit-sporen (admin).
 *
 * GET /api/v1/audit-log?source=all|garage_register|peppol|invoice_email&limit=100
 * (per_page wordt als alias van limit aanvaard — frontend-contract)
 * Aggregeert garage_register_audit, peppol_log en invoice_emails in één
 * genormaliseerde lijst; schrijft zelf niets.
 */
class AuditLogController extends Controller
{
    /** @var string[] */
    public const SOURCES = ['all', 'garage_register', 'peppol', 'invoice_email', 'security'];

    public function index(): Response
    {
        $this->requirePermission('audit', 'index');
        $source = (string) ($this->request->getQuery('source') ?? 'all');
        if (!in_array($source, self::SOURCES, true)) {
            return $this->error(
                'source moet een van zijn: ' . implode(', ', self::SOURCES),
                'VALIDATION_ERROR',
                [],
                422
            );
        }
        // limit is canoniek; per_page is de frontend-alias. Niet-numeriek
        // valt terug op 100 i.p.v. stil 1 te worden via (int)-cast.
        $limitRaw = $this->request->getQuery('limit') ?? $this->request->getQuery('per_page') ?? 100;
        $limit = is_numeric($limitRaw) ? max(1, min((int) $limitRaw, 500)) : 100;
        $items = [];

        if ($source === 'all' || $source === 'garage_register') {
            foreach (
                Database::fetchAll(
                    "SELECT id, register_id, action, changed_by, created_at
                 FROM garage_register_audit ORDER BY id DESC LIMIT {$limit}"
                ) as $row
            ) {
                $items[] = [
                    'source' => 'garage_register',
                    'id' => (int) $row['id'],
                    'entity_id' => (int) $row['register_id'],
                    'action' => $row['action'],
                    'actor' => $row['changed_by'],
                    'created_at' => $row['created_at'],
                ];
            }
        }
        if ($source === 'all' || $source === 'peppol') {
            foreach (
                Database::fetchAll(
                    "SELECT id, invoice_id, action, storecove_id, error_message, created_at
                 FROM peppol_log ORDER BY id DESC LIMIT {$limit}"
                ) as $row
            ) {
                $items[] = [
                    'source' => 'peppol',
                    'id' => (int) $row['id'],
                    'entity_id' => (int) $row['invoice_id'],
                    'action' => $row['action'],
                    'actor' => $row['storecove_id'],
                    'error' => $row['error_message'],
                    'created_at' => $row['created_at'],
                ];
            }
        }
        if ($source === 'all' || $source === 'invoice_email') {
            foreach (
                Database::fetchAll(
                    "SELECT id, invoice_id, sent_to, status, sent_at
                 FROM invoice_emails ORDER BY id DESC LIMIT {$limit}"
                ) as $row
            ) {
                $items[] = [
                    'source' => 'invoice_email',
                    'id' => (int) $row['id'],
                    'entity_id' => (int) $row['invoice_id'],
                    'action' => $row['status'],
                    'actor' => $row['sent_to'],
                    'created_at' => $row['sent_at'],
                ];
            }
        }
        if ($source === 'all' || $source === 'security') {
            try {
                foreach (
                    Database::fetchAll(
                        "SELECT id, actor_user_id, target_user_id, action, created_at
                     FROM security_audit_log ORDER BY id DESC LIMIT {$limit}"
                    ) as $row
                ) {
                    $items[] = [
                        'source' => 'security',
                        'id' => (int) $row['id'],
                        'entity_id' => $row['target_user_id'] !== null
                            ? (int) $row['target_user_id'] : null,
                        'action' => $row['action'],
                        'actor' => $row['actor_user_id'] !== null
                            ? (int) $row['actor_user_id'] : null,
                        'created_at' => $row['created_at'],
                    ];
                }
            } catch (\Throwable) {
                // security_audit_log bestaat vanaf v41; oudere DB's
                // geven de andere bronnen gewoon terug.
            }
        }
        usort(
            $items,
            static fn(array $a, array $b): int => strcmp(
                (string) $b['created_at'],
                (string) $a['created_at']
            )
        );
        $items = array_slice($items, 0, $limit);
        return $this->success(['items' => $items, 'total' => count($items), 'source' => $source]);
    }
}
