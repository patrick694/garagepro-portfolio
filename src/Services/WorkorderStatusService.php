<?php

declare(strict_types=1);

namespace GaragePro\Services;

use GaragePro\Core\Database;
use GaragePro\Services\NotificationService;

/**
 * WorkorderStatusService
 *
 * Centrale service voor alle statuswissels op werkorders.
 * Vervangt de drie private methodes in WorkorderController:
 *   validateStatusTransition(), logStatusHistory(), doStatusChange()
 *
 * Gebruikt StatusCache als transitie-registry (leest uit status_definitions tabel).
 * De DB-status van de werkorder wordt ALTIJD vers gelezen vóór elke wissel
 * om race-conditions te voorkomen.
 */
class WorkorderStatusService
{
    private StatusCache $cache;

    public function __construct()
    {
        $this->cache = new StatusCache();
    }

    // -------------------------------------------------------------------------
    // Publiek API
    // -------------------------------------------------------------------------

    /**
     * Valideer of een overgang tussen twee statussen toegestaan is.
     *
     * Equivalent aan StatusRegistry::isValidTransition() uit het architectuurvoorstel,
     * maar gebaseerd op de DB-tabel status_definitions (via APCu-cache).
     *
     * @return array{valid: bool, message: string, allowed?: string[]}
     */
    public function validateTransition(string $fromStatus, string $toStatus): array
    {
        if ($fromStatus === $toStatus) {
            return ['valid' => true, 'message' => 'Geen statuswijziging'];
        }

        // INVOICED mag alleen via de factuurservice (InvoiceService::
        // markWorkorderInvoiced), zodat de status altijd een actieve
        // factuur impliceert en annuleren/verwijderen hem terugdraait.
        // GP-082: DELIVERED alleen via het aflever-endpoint
        // (checklist + km-uit + bevestiging openstaande punten).
        if ($toStatus === 'DELIVERED') {
            return [
                'valid' => false,
                'message' => 'Afleveren kan alleen via de afsluitchecklist (deliver)',
                'allowed' => [],
            ];
        }

        if ($toStatus === 'INVOICED') {
            return [
                'valid' => false,
                'message' => 'Gefactureerd kan alleen via het aanmaken van een factuur',
                'allowed' => [],
            ];
        }

        $statusDef = $this->cache->getByCode($fromStatus);

        if (!$statusDef) {
            return ['valid' => false, 'message' => "Onbekende status: {$fromStatus}"];
        }

        $allowed = $this->cache->getTransitions($fromStatus);

        if (!in_array($toStatus, $allowed)) {
            return [
                'valid'   => false,
                'message' => "Status transitie van '{$statusDef['display_name']}' naar '{$toStatus}' niet toegestaan",
                'allowed' => $allowed,
            ];
        }

        return ['valid' => true, 'message' => 'Transitie toegestaan'];
    }

    /**
     * Voer een statuswissel uit.
     *
     * Stappen:
     *  1. Lees huidige status VERS uit DB (geen cache — voorkomt race conditions)
     *  2. Valideer de transitie via StatusCache
     *  3. UPDATE workorders.status
     *  4. INSERT workorder_status_history
     *  5. Stuur notificatie (nooit fataal — logt alleen bij fout)
     *
     * @param  int         $workorderId
     * @param  string      $newStatus
     * @param  array       $user    JWT-payload: bevat user_id, name, role
     * @param  string|null $reason  Optionele reden voor de wissel
     * @return array{old_status: string, new_status: string, notification: array|null}
     *
     * @throws \InvalidArgumentException  Als de transitie niet is toegestaan
     * @throws \RuntimeException          Als de werkorder niet gevonden werd
     */
    public function change(int $workorderId, string $newStatus, array $user, ?string $reason = null): array
    {
        $db = Database::getInstance();

        // 1. Lees actuele status VERS uit DB
        $stmt = $db->prepare('SELECT status FROM workorders WHERE id = ? LIMIT 1');
        $stmt->execute([$workorderId]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$row) {
            throw new \RuntimeException("Werkorder #{$workorderId} niet gevonden");
        }

        $oldStatus = $row['status'];

        // 2. Valideer transitie
        $validation = $this->validateTransition($oldStatus, $newStatus);
        if (!$validation['valid']) {
            throw new \InvalidArgumentException($validation['message']);
        }

        // Goedkeuring afdwingen: vanuit WAITING_APPROVAL verder werken
        // kan niet zolang er een revisie op klantgoedkeuring wacht.
        if ($oldStatus === 'WAITING_APPROVAL' && $newStatus === 'IN_PROGRESS') {
            $pending = Database::fetchOne(
                "SELECT COUNT(*) AS c FROM workorder_revisions WHERE workorder_id = ? AND status = 'pending'",
                [$workorderId]
            );
            if ((int) ($pending['c'] ?? 0) > 0) {
                throw new \InvalidArgumentException(
                    'Er wacht nog een revisie op goedkeuring van de klant'
                );
            }
        }

        // 3+4. UPDATE (optimistische lock op oude status) + history atomair.
        // Als caller al een transactie open heeft, daarin meedoen.
        $ownTx = !$db->inTransaction();
        if ($ownTx) {
            $db->beginTransaction();
        }
        try {
            // completed_date server-side: zetten bij COMPLETED, wissen
            // als het werkorder weer open gaat; INVOICED behoudt hem.
            // pending_approval volgt WAITING_APPROVAL.
            $stmt = $db->prepare(
                'UPDATE workorders SET status = ?, updated_at = NOW(), '
                . 'completed_date = CASE WHEN ? = \'COMPLETED\' THEN CURDATE() '
                . 'WHEN ? IN (\'OPEN\', \'IN_PROGRESS\', \'WAITING_PARTS\', \'WAITING_APPROVAL\', \'CANCELLED\') THEN NULL '
                . 'ELSE completed_date END, '
                . 'pending_approval = ? '
                . 'WHERE id = ? AND status = ?'
            );
            $stmt->execute([
                $newStatus,
                $newStatus,
                $newStatus,
                $newStatus === 'WAITING_APPROVAL' ? 1 : 0,
                $workorderId,
                $oldStatus,
            ]);
            if ($stmt->rowCount() === 0) {
                throw new \RuntimeException('Status is intussen gewijzigd, probeer opnieuw');
            }
            $this->insertHistoryRecord($workorderId, $oldStatus, $newStatus, $reason, $user);
            if ($ownTx) {
                $db->commit();
            }
        } catch (\Throwable $e) {
            if ($ownTx) {
                try {
                    $db->rollBack();
                } catch (\Throwable) {
                }
            }
            throw $e;
        }

        // 5. Notificatie (nooit fataal)
        $notification = $this->sendNotification($workorderId, $newStatus, $oldStatus);

        // 5b. Car-Pass automatisch klaarzetten bij afronden (nooit fataal).
        if ($newStatus === 'COMPLETED' && $oldStatus !== 'COMPLETED') {
            (new CarPassService())->queueIfAutoEnabled($workorderId);
        }

        // 6. Timer-orchestrator (nooit fataal — blokkeert statuswijziging nooit)
        try {
            (new \GaragePro\Services\BridgeTimeOrchestrator())->handleStatusChange($workorderId, $newStatus);
        } catch (\Throwable $orchEx) {
            error_log("[WorkorderStatusService] Orchestrator fout WO#{$workorderId}: " . $orchEx->getMessage());
        }

        return [
            'old_status'   => $oldStatus,
            'new_status'   => $newStatus,
            'notification' => $notification,
        ];
    }

    /**
     * Geef alle beschikbare transities voor een werkorder.
     *
     * Equivalent aan StatusRegistry::getAllowedNextStatuses(), gesorteerd op sort_order.
     *
     * @return array{current_status: array, available_transitions: array, total: int}
     * @throws \RuntimeException Als de werkorder niet gevonden werd
     */
    public function getAvailableTransitions(int $workorderId): array
    {
        $db = Database::getInstance();

        $stmt = $db->prepare('SELECT status FROM workorders WHERE id = ? LIMIT 1');
        $stmt->execute([$workorderId]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$row) {
            throw new \RuntimeException("Werkorder #{$workorderId} niet gevonden");
        }

        $currentStatus     = $row['status'];
        $currentStatusInfo = $this->cache->getByCode($currentStatus);
        $targetCodes       = $this->cache->getTransitions($currentStatus);

        // Filter en sorteer doelstatussen op sort_order
        $allStatuses       = $this->cache->getAll();
        $available         = array_values(array_filter(
            $allStatuses,
            // INVOICED niet aanbieden: alleen via factuur aanmaken.
            fn($s) => in_array($s['status_code'], $targetCodes)
                && $s['status_code'] !== 'INVOICED'
                && $s['status_code'] !== 'DELIVERED'
        ));
        usort($available, fn($a, $b) => ($a['sort_order'] ?? 0) <=> ($b['sort_order'] ?? 0));

        return [
            'workorder_id'          => $workorderId,
            'current_status'        => [
                'code'         => $currentStatus,
                'display_name' => $currentStatusInfo['display_name'] ?? $currentStatus,
                'color'        => $currentStatusInfo['color']        ?? 'gray',
                'icon'         => $currentStatusInfo['icon']         ?? 'fa-circle',
                'category'     => $currentStatusInfo['category']     ?? 'unknown',
            ],
            'available_transitions' => $available,
            'total'                 => count($available),
        ];
    }

    /**
     * Haal de volledige statushistorie op voor een werkorder.
     *
     * Geeft display namen (via JOIN op status_definitions) plus kleur/icoon info.
     * Gesorteerd op datum — nieuwste eerst.
     *
     * @return array{workorder_id: int, history: array, total: int}
     */
    public function getHistory(int $workorderId): array
    {
        $db = Database::getInstance();

        $stmt = $db->prepare("
            SELECT
                wsh.*,
                from_sd.display_name  AS from_status_name,
                to_sd.display_name    AS to_status_name
            FROM workorder_status_history wsh
            LEFT JOIN status_definitions from_sd
                ON wsh.from_status = from_sd.status_code COLLATE utf8mb4_unicode_ci
            LEFT JOIN status_definitions to_sd
                ON wsh.to_status = to_sd.status_code COLLATE utf8mb4_unicode_ci
            WHERE wsh.workorder_id = ?
            ORDER BY wsh.created_at DESC
        ");
        $stmt->execute([$workorderId]);
        $rawHistory = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        // Verrijk met kleur/icoon uit StatusCache (geen extra DB-queries)
        $history = array_map(function (array $row) {
            $fromInfo = $this->cache->getByCode($row['from_status'] ?? '') ?? [];
            $toInfo   = $this->cache->getByCode($row['to_status']   ?? '') ?? [];
            $row['from_color'] = $fromInfo['color'] ?? 'gray';
            $row['from_icon']  = $fromInfo['icon']  ?? 'fa-circle';
            $row['to_color']   = $toInfo['color']   ?? 'gray';
            $row['to_icon']    = $toInfo['icon']     ?? 'fa-circle';
            return $row;
        }, $rawHistory);

        return [
            'workorder_id' => $workorderId,
            'history'      => $history,
            'total'        => count($history),
        ];
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    /**
     * Sla een statuswissel op in workorder_status_history.
     * Transition-type wordt bepaald op basis van sort_order uit de cache.
     */
    private function insertHistoryRecord(
        int $workorderId,
        string $fromStatus,
        string $toStatus,
        ?string $reason,
        array $user
    ): void {
        $db = Database::getInstance();

        // Bepaal transitietype via sort_order (cache — geen extra DB-query)
        $oldOrder = (int) ($this->cache->getByCode($fromStatus)['sort_order'] ?? 0);
        $newOrder = (int) ($this->cache->getByCode($toStatus)['sort_order']   ?? 0);

        if ($newOrder > $oldOrder) {
            $transitionType = 'forward';
        } elseif ($newOrder < $oldOrder) {
            $transitionType = 'backward';
        } else {
            $transitionType = 'skip';
        }

        $stmt = $db->prepare(
            'INSERT INTO workorder_status_history
                    (workorder_id, from_status, to_status, transition_type, reason, changed_by, changed_by_name, changed_by_role)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $workorderId,
            $fromStatus,
            $toStatus,
            $transitionType,
            $reason,
            $user['user_id'] ?? null,
            $user['name']    ?? 'System',
            $user['role']    ?? null,
        ]);
    }

    /**
     * Stuur statusnotificatie — nooit fataal voor de werkorder-wissel.
     */
    private function sendNotification(int $workorderId, string $newStatus, string $oldStatus): array
    {
        try {
            $notifService = new NotificationService();
            return $notifService->sendWerkorderStatusEmail($workorderId, $newStatus, $oldStatus);
        } catch (\Throwable $e) {
            // Notificatiefout breekt de statuswissel NIET
            error_log("[WorkorderStatusService] Notificatie mislukt WO#{$workorderId}: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
}
