<?php

declare(strict_types=1);

namespace GaragePro\Services;

use GaragePro\Core\Database;
use GaragePro\Core\Service;

/**
 * InAppNotificationService — Server-side in-app notificaties
 *
 * Beheert CRUD + automatische generatie van notificaties:
 * - Vervallen facturen
 * - Verlopen keuringen
 * - Lage voorraad
 * - Aflopende contracten
 * - Vastgelopen werkorders
 *
 * Deduplicatie via dedup_key kolom.
 */
class InAppNotificationService extends Service
{
    public function __construct()
    {
        parent::__construct();
    }

    // ========================================================================
    // CRUD OPERATIONS
    // ========================================================================

    /**
     * Haal notificaties op voor een gebruiker (gepagineerd).
     */
    public function getForUser(int $userId, int $limit = 50, int $offset = 0, ?string $module = null): array
    {
        $where = "WHERE user_id = ? AND deleted_at IS NULL";
        $params = [$userId];

        if ($module) {
            $where .= " AND module = ?";
            $params[] = $module;
        }

        $total = (int)Database::fetchOne(
            "SELECT COUNT(*) AS cnt FROM notifications {$where}",
            $params
        )['cnt'];

        $limitInt = (int)$limit;
        $offsetInt = (int)$offset;

        $items = Database::fetchAll(
            "SELECT * FROM notifications {$where} ORDER BY created_at DESC LIMIT {$limitInt} OFFSET {$offsetInt}",
            $params
        );

        return [
            'items' => $items,
            'total' => $total,
            'unread' => $this->getUnreadCount($userId),
        ];
    }

    /**
     * Ongelezen teller voor een gebruiker.
     */
    public function getUnreadCount(int $userId): int
    {
        $row = Database::fetchOne(
            "SELECT COUNT(*) AS cnt FROM notifications WHERE user_id = ? AND read_at IS NULL AND deleted_at IS NULL",
            [$userId]
        );
        return (int)($row['cnt'] ?? 0);
    }

    /**
     * Markeer een notificatie als gelezen.
     */
    public function markRead(int $id, int $userId): bool
    {
        $stmt = Database::execute(
            "UPDATE notifications SET read_at = NOW() WHERE id = ? AND user_id = ? AND read_at IS NULL",
            [$id, $userId]
        );
        return $stmt->rowCount() > 0;
    }

    /**
     * Markeer alle notificaties als gelezen voor een gebruiker.
     */
    public function markAllRead(int $userId): int
    {
        $stmt = Database::execute(
            "UPDATE notifications SET read_at = NOW() WHERE user_id = ? AND read_at IS NULL AND deleted_at IS NULL",
            [$userId]
        );
        return $stmt->rowCount();
    }

    /**
     * Soft-delete een notificatie.
     */
    public function delete(int $id, int $userId): bool
    {
        $stmt = Database::execute(
            "UPDATE notifications SET deleted_at = NOW() WHERE id = ? AND user_id = ?",
            [$id, $userId]
        );
        return $stmt->rowCount() > 0;
    }

    /**
     * Verwijder oude gelezen notificaties (cleanup).
     */
    public function cleanup(int $daysOld = 30): int
    {
        $stmt = Database::execute(
            "DELETE FROM notifications WHERE read_at IS NOT NULL AND read_at < DATE_SUB(NOW(), INTERVAL ? DAY)",
            [$daysOld]
        );
        return $stmt->rowCount();
    }

    /**
     * Maak een notificatie aan (met deduplicatie).
     */
    public function create(
        int $userId,
        string $type,
        string $title,
        string $message,
        string $module = 'systeem',
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $dedupKey = null
    ): ?int {
        // Deduplicatie: als er al een ongelezen notificatie is met dezelfde key, skip
        if ($dedupKey) {
            $existing = Database::fetchOne(
                "SELECT id FROM notifications WHERE user_id = ? AND dedup_key = ? AND read_at IS NULL AND deleted_at IS NULL",
                [$userId, $dedupKey]
            );
            if ($existing) {
                return null; // Al aanwezig
            }
        }

        Database::execute(
            "INSERT INTO notifications (user_id, type, title, message, module, reference_type, reference_id, dedup_key, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())",
            [$userId, $type, $title, $message, $module, $referenceType, $referenceId, $dedupKey]
        );

        return (int)Database::lastInsertId();
    }

    // ========================================================================
    // AUTO-GENERATION — Domeinlogica
    // ========================================================================

    /**
     * Genereer automatische notificaties voor alle admin/medewerker users.
     */
    public function generateAutoNotifications(): array
    {
        $stats = [
            'overdue_invoices' => 0,
            'expiring_keuringen' => 0,
            'low_stock' => 0,
            'expiring_contracts' => 0,
            'stalled_workorders' => 0,
        ];

        // Haal alle actieve staff users op
        $users = Database::fetchAll(
            "SELECT id FROM users WHERE is_active = 1 AND role IN ('admin', 'monteur', 'receptie', 'boekhouding')"
        );
        $userIds = array_column($users, 'id');

        if (empty($userIds)) {
            return $stats;
        }

        $stats['overdue_invoices'] = $this->checkOverdueInvoices($userIds);
        $stats['expiring_keuringen'] = $this->checkExpiringKeuringen($userIds);
        $stats['low_stock'] = $this->checkLowStock($userIds);
        $stats['expiring_contracts'] = $this->checkExpiringContracts($userIds);
        $stats['stalled_workorders'] = $this->checkStalledWorkorders($userIds);

        return $stats;
    }

    private function checkOverdueInvoices(array $userIds): int
    {
        $count = 0;
        $invoices = Database::fetchAll(
            "SELECT id, invoice_number, (SELECT name FROM customers WHERE id = invoices.customer_id) AS customer_name, total AS total_amount, due_date
             FROM invoices
             WHERE payment_status = 'verstuurd'
               AND due_date < CURDATE()
               AND deleted_at IS NULL
             ORDER BY due_date ASC
             LIMIT 50"
        );

        foreach ($invoices as $inv) {
            $dedupKey = "overdue_invoice_{$inv['id']}";
            $days = (int)((time() - strtotime($inv['due_date'])) / 86400);
            $total = number_format((float)$inv['total_amount'], 2, ',', '.');

            foreach ($userIds as $uid) {
                $created = $this->create(
                    (int)$uid,
                    'warning',
                    "Factuur {$inv['invoice_number']} vervallen",
                    "Factuur voor {$inv['customer_name']} (EUR {$total}) is {$days} dagen over de vervaldatum.",
                    'facturatie',
                    'invoice',
                    (int)$inv['id'],
                    $dedupKey
                );
                if ($created) {
                    $count++;
                }
            }
        }

        return $count;
    }

    /**
     * Keuringen: vehicles.keurings_datum is het veld (niet next_inspection).
     * Kolommen: make (merk), model, license_plate, keurings_datum
     * Geen deleted_at in vehicles tabel.
     */
    private function checkExpiringKeuringen(array $userIds): int
    {
        $count = 0;
        $vehicles = Database::fetchAll(
            "SELECT v.id, v.license_plate, v.make, v.model, v.keurings_datum,
                    c.name AS customer_name, c.first_name AS customer_first_name
             FROM vehicles v
             LEFT JOIN customers c ON c.id = v.customer_id
             WHERE v.keurings_datum IS NOT NULL
               AND v.keurings_datum BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
               AND v.is_active = 1
             ORDER BY v.keurings_datum ASC
             LIMIT 50"
        );

        foreach ($vehicles as $v) {
            $month = date('Y-m', strtotime($v['keurings_datum']));
            $dedupKey = "keuring_{$v['id']}_{$month}";
            $date = date('d/m/Y', strtotime($v['keurings_datum']));
            $klant = trim(($v['customer_first_name'] ?? '') . ' ' . ($v['customer_name'] ?? ''));
            $voertuig = trim(($v['make'] ?? '') . ' ' . ($v['model'] ?? '')) ?: $v['license_plate'];

            foreach ($userIds as $uid) {
                $created = $this->create(
                    (int)$uid,
                    'info',
                    "Keuring verloopt: {$v['license_plate']}",
                    "Keuring van {$voertuig}" . ($klant ? " ({$klant})" : "") . " verloopt op {$date}.",
                    'voertuigen',
                    'vehicle',
                    (int)$v['id'],
                    $dedupKey
                );
                if ($created) {
                    $count++;
                }
            }
        }

        return $count;
    }

    /**
     * Stock: part_name (niet name), minimum_quantity (niet min_quantity).
     * Geen deleted_at in stock_items tabel.
     */
    private function checkLowStock(array $userIds): int
    {
        $count = 0;
        $items = Database::fetchAll(
            "SELECT id, part_name, quantity, minimum_quantity
             FROM stock_items
             WHERE quantity <= minimum_quantity
               AND minimum_quantity > 0
               AND is_active = 1
             LIMIT 50"
        );

        foreach ($items as $item) {
            $dedupKey = "low_stock_{$item['id']}";

            foreach ($userIds as $uid) {
                $created = $this->create(
                    (int)$uid,
                    'warning',
                    "Lage voorraad: {$item['part_name']}",
                    "Voorraad van {$item['part_name']} is {$item['quantity']} (minimum: {$item['minimum_quantity']}).",
                    'stock',
                    'stock_item',
                    (int)$item['id'],
                    $dedupKey
                );
                if ($created) {
                    $count++;
                }
            }
        }

        return $count;
    }

    /**
     * Contracts: heeft customer_name direct, geen deleted_at.
     */
    private function checkExpiringContracts(array $userIds): int
    {
        $count = 0;
        $contracts = Database::fetchAll(
            "SELECT id, contract_number, end_date, customer_name
             FROM contracts
             WHERE end_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
               AND status = 'actief'
             LIMIT 50"
        );

        foreach ($contracts as $ct) {
            $dedupKey = "contract_expiry_{$ct['id']}";
            $date = date('d/m/Y', strtotime($ct['end_date']));

            foreach ($userIds as $uid) {
                $created = $this->create(
                    (int)$uid,
                    'info',
                    "Contract verloopt: {$ct['contract_number']}",
                    "Contract {$ct['contract_number']}" . (!empty($ct['customer_name']) ? " van {$ct['customer_name']}" : "") . " verloopt op {$date}.",
                    'contracten',
                    'contract',
                    (int)$ct['id'],
                    $dedupKey
                );
                if ($created) {
                    $count++;
                }
            }
        }

        return $count;
    }

    /**
     * Workorders: workorder_number (niet wo_number),
     * status UPPERCASE: IN_PROGRESS, WAITING_PARTS
     * Geen deleted_at.
     */
    private function checkStalledWorkorders(array $userIds): int
    {
        $count = 0;
        $workorders = Database::fetchAll(
            "SELECT id, workorder_number, status, updated_at, customer_name
             FROM workorders
             WHERE status IN ('IN_PROGRESS', 'WAITING_PARTS')
               AND updated_at < DATE_SUB(NOW(), INTERVAL 7 DAY)
             ORDER BY updated_at ASC
             LIMIT 50"
        );

        foreach ($workorders as $wo) {
            $dedupKey = "stalled_wo_{$wo['id']}";
            $days = (int)((time() - strtotime($wo['updated_at'])) / 86400);
            $statusLabel = match ($wo['status']) {
                'IN_PROGRESS' => 'in behandeling',
                'WAITING_PARTS' => 'wacht op onderdelen',
                default => strtolower($wo['status']),
            };

            foreach ($userIds as $uid) {
                $created = $this->create(
                    (int)$uid,
                    'warning',
                    "Werkorder {$wo['workorder_number']} stil",
                    "Werkorder {$wo['workorder_number']}" . (!empty($wo['customer_name']) ? " ({$wo['customer_name']})" : "") . " staat al {$days} dagen op '{$statusLabel}'.",
                    'werkorders',
                    'workorder',
                    (int)$wo['id'],
                    $dedupKey
                );
                if ($created) {
                    $count++;
                }
            }
        }

        return $count;
    }
}
