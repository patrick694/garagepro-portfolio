<?php

declare(strict_types=1);

namespace GaragePro\Repositories\Implementations;

use GaragePro\Core\Repository;
use GaragePro\Core\Database;
use GaragePro\Repositories\Interfaces\OrderRepositoryInterface;

/**
 * MySQL Order Repository — V2
 *
 * Bestellingenbeheer met order_number, subtotaal/btw/totaal,
 * ontvangstregistratie, statushistorie en gepagineerde filtering.
 */
class MySQLOrderRepository extends Repository implements OrderRepositoryInterface
{
    protected string $table = 'orders';

    /**
     * Haal bestelling op met leverancier- en werkorderinfo.
     */
    public function findById(int $id): ?array
    {
        $sql = "SELECT o.*, s.name AS supplier_name, s.supplier_number,
                       w.workorder_number
                FROM {$this->table} o
                JOIN suppliers s ON o.supplier_id = s.id
                LEFT JOIN workorders w ON o.workorder_id = w.id
                WHERE o.id = ?";
        $order = Database::fetchOne($sql, [$id]);

        if ($order) {
            $order['items'] = $this->getItems($id);
        }

        return $order;
    }

    public function findBySupplier(int $supplierId): array
    {
        $sql = "SELECT o.*, s.name AS supplier_name
                FROM {$this->table} o
                JOIN suppliers s ON o.supplier_id = s.id
                WHERE o.supplier_id = ? ORDER BY o.created_at DESC";
        return Database::fetchAll($sql, [$supplierId]);
    }

    public function findByWorkorder(int $workorderId): array
    {
        $sql = "SELECT o.*, s.name AS supplier_name
                FROM {$this->table} o
                JOIN suppliers s ON o.supplier_id = s.id
                WHERE o.workorder_id = ? ORDER BY o.created_at DESC";
        return Database::fetchAll($sql, [$workorderId]);
    }

    public function findByStatus(string $status): array
    {
        $sql = "SELECT o.*, s.name AS supplier_name
                FROM {$this->table} o
                JOIN suppliers s ON o.supplier_id = s.id
                WHERE o.status = ? ORDER BY o.created_at DESC";
        return Database::fetchAll($sql, [$status]);
    }

    public function create(array $data): ?int
    {
        $allowed = [
            'order_number', 'supplier_id', 'workorder_id', 'supplier_reference',
            'subtotal', 'vat_amount', 'total_price', 'currency', 'vat_percentage',
            'status', 'expected_delivery', 'actual_delivery_date', 'ordered_at',
            'delivered_at', 'tracking_number', 'hide_prices', 'notes',
            'created_by', 'created_at', 'updated_at',
        ];
        $filtered = array_intersect_key($data, array_flip($allowed));
        $filtered['created_at'] = $filtered['created_at'] ?? date('Y-m-d H:i:s');
        $filtered['updated_at'] = date('Y-m-d H:i:s');

        $columns = implode(', ', array_keys($filtered));
        $placeholders = implode(', ', array_fill(0, count($filtered), '?'));
        $sql = "INSERT INTO {$this->table} ({$columns}) VALUES ({$placeholders})";

        Database::execute($sql, array_values($filtered));
        return (int)Database::lastInsertId() ?: null;
    }

    public function update(int $id, array $data): bool
    {
        $allowed = [
            'order_number', 'supplier_id', 'workorder_id', 'supplier_reference',
            'subtotal', 'vat_amount', 'total_price', 'currency', 'vat_percentage',
            'status', 'expected_delivery', 'actual_delivery_date', 'ordered_at',
            'delivered_at', 'tracking_number', 'hide_prices', 'notes',
            'created_by', 'updated_at',
        ];
        $data = array_intersect_key($data, array_flip($allowed));
        $data['updated_at'] = date('Y-m-d H:i:s');
        return parent::update($id, $data);
    }

    public function delete(int $id): bool
    {
        return parent::delete($id);
    }

    // ── Status ─────────────────────────────────────────────────────────

    public function updateStatus(int $id, string $status): bool
    {
        $order = Database::fetchOne("SELECT status FROM {$this->table} WHERE id = ?", [$id]);
        $oldStatus = $order['status'] ?? null;

        $updates = ['status' => $status, 'updated_at' => date('Y-m-d H:i:s')];

        if ($status === 'ORDERED') {
            $updates['ordered_at'] = date('Y-m-d H:i:s');
        }
        if ($status === 'DELIVERED') {
            $updates['delivered_at'] = date('Y-m-d H:i:s');
            $updates['actual_delivery_date'] = date('Y-m-d');
        }

        $result = parent::update($id, $updates);

        // Audit trail
        $this->addStatusHistory($id, $oldStatus, $status);

        return $result;
    }

    public function addStatusHistory(int $orderId, ?string $oldStatus, string $newStatus, ?int $changedBy = null, ?string $notes = null): void
    {
        $sql = "INSERT INTO order_status_history (order_id, old_status, new_status, changed_by, notes) VALUES (?, ?, ?, ?, ?)";
        Database::execute($sql, [$orderId, $oldStatus, $newStatus, $changedBy, $notes]);
    }

    public function getStatusHistory(int $orderId): array
    {
        $sql = "SELECT * FROM order_status_history WHERE order_id = ? ORDER BY created_at ASC";
        return Database::fetchAll($sql, [$orderId]);
    }

    // ── Items ──────────────────────────────────────────────────────────

    public function getItems(int $orderId): array
    {
        $sql = "SELECT * FROM order_items WHERE order_id = ? ORDER BY id";
        return Database::fetchAll($sql, [$orderId]);
    }

    public function addItem(int $orderId, array $itemData): ?int
    {
        $allowed = [
            'stock_item_id', 'part_code', 'part_name', 'quantity', 'unit_price',
            'currency', 'supplier_part_code', 'notes',
            'is_on_workorder', 'workorder_line_id',
        ];
        $itemData = array_intersect_key($itemData, array_flip($allowed));
        $itemData['order_id'] = $orderId;

        $columns = implode(', ', array_keys($itemData));
        $placeholders = implode(', ', array_fill(0, count($itemData), '?'));
        $sql = "INSERT INTO order_items ({$columns}) VALUES ({$placeholders})";

        Database::execute($sql, array_values($itemData));
        $itemId = (int)Database::lastInsertId() ?: null;

        // Herbereken totalen
        $this->recalculateTotals($orderId);

        return $itemId;
    }

    public function updateItem(int $itemId, array $data): bool
    {
        // Alleen bekende kolommen interpoleren (incl. interne ontvangstvelden
        // die alleen OrderService::receiveItems zet)
        $allowed = [
            'stock_item_id', 'part_code', 'part_name', 'quantity', 'unit_price',
            'received_quantity', 'is_received', 'currency',
            'supplier_part_code', 'notes', 'is_on_workorder', 'workorder_line_id',
        ];
        $data = array_intersect_key($data, array_flip($allowed));
        if ($data === []) {
            return false;
        }

        $setClause = implode(', ', array_map(fn($key) => "{$key} = ?", array_keys($data)));
        $params = array_values($data);
        $params[] = $itemId;

        $sql = "UPDATE order_items SET {$setClause} WHERE id = ?";
        Database::execute($sql, $params);

        // Haal order_id op voor herberekening
        $item = Database::fetchOne("SELECT order_id FROM order_items WHERE id = ?", [$itemId]);
        if ($item) {
            $this->recalculateTotals((int)$item['order_id']);
        }

        return true;
    }

    public function removeItem(int $itemId): bool
    {
        // Haal order_id op vóór verwijdering
        $item = Database::fetchOne("SELECT order_id FROM order_items WHERE id = ?", [$itemId]);

        $sql = "DELETE FROM order_items WHERE id = ?";
        Database::execute($sql, [$itemId]);

        if ($item) {
            $this->recalculateTotals((int)$item['order_id']);
        }

        return true;
    }

    // ── Totalen herberekenen ───────────────────────────────────────────

    /**
     * Herbereken subtotaal, btw en totaal op basis van bestellijnen.
     */
    public function recalculateTotals(int $orderId): void
    {
        $sql = "SELECT COALESCE(SUM(quantity * unit_price), 0) AS subtotal FROM order_items WHERE order_id = ?";
        $result = Database::fetchOne($sql, [$orderId]);
        $subtotal = round((float)($result['subtotal'] ?? 0), 2);

        $order = Database::fetchOne("SELECT vat_percentage FROM {$this->table} WHERE id = ?", [$orderId]);
        $vatPct = (float)($order['vat_percentage'] ?? 21.00);

        $vatAmount = round($subtotal * $vatPct / 100, 2);
        $total = round($subtotal + $vatAmount, 2);

        Database::execute(
            "UPDATE {$this->table} SET subtotal = ?, vat_amount = ?, total_price = ?, updated_at = ? WHERE id = ?",
            [$subtotal, $vatAmount, $total, date('Y-m-d H:i:s'), $orderId]
        );
    }

    // ── Nummergeneratie ────────────────────────────────────────────────

    public function generateOrderNumber(): string
    {
        $year = date('Y');
        $sql = "SELECT order_number FROM {$this->table} WHERE order_number LIKE ? ORDER BY id DESC LIMIT 1";
        $last = Database::fetchOne($sql, ["BES-{$year}-%"]);

        if ($last && preg_match('/BES-\d{4}-(\d+)/', $last['order_number'], $m)) {
            $next = (int)$m[1] + 1;
        } else {
            $next = 1;
        }

        return "BES-{$year}-" . str_pad((string)$next, 4, '0', STR_PAD_LEFT);
    }

    // ── Gepagineerde filtering ─────────────────────────────────────────

    public function paginate(int $page = 1, int $perPage = 50, array $filters = []): array
    {
        $where = [];
        $params = [];
        $joins = "JOIN suppliers s ON o.supplier_id = s.id LEFT JOIN workorders w ON o.workorder_id = w.id";

        if (!empty($filters['status'])) {
            $where[] = 'o.status = ?';
            $params[] = $filters['status'];
        }
        if (!empty($filters['supplier_id'])) {
            $where[] = 'o.supplier_id = ?';
            $params[] = $filters['supplier_id'];
        }
        if (!empty($filters['workorder_id'])) {
            $where[] = 'o.workorder_id = ?';
            $params[] = $filters['workorder_id'];
        }
        if (!empty($filters['search'])) {
            $like = "%{$filters['search']}%";
            $where[] = '(o.order_number LIKE ? OR o.supplier_reference LIKE ? OR s.name LIKE ? OR s.supplier_number LIKE ? OR w.workorder_number LIKE ?)';
            array_push($params, $like, $like, $like, $like, $like);
        }

        $whereClause = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $countSql = "SELECT COUNT(*) as total FROM {$this->table} o {$joins} {$whereClause}";
        $countResult = Database::fetchOne($countSql, $params);
        $total = (int)($countResult['total'] ?? 0);

        $page = min(max(1, $page), 1000000);
        $perPage = min(max(1, $perPage), 1000);
        $offset = ($page - 1) * $perPage;
        $dataSql = "SELECT o.*, s.name AS supplier_name, s.supplier_number, w.workorder_number
                    FROM {$this->table} o {$joins} {$whereClause}
                    ORDER BY o.created_at DESC LIMIT ? OFFSET ?";
        $dataParams = array_merge($params, [$perPage, $offset]);
        $data = Database::fetchAll($dataSql, $dataParams);

        return [
            'data' => $data,
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'total_pages' => (int)ceil($total / $perPage),
            ],
        ];
    }
}
