<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\Database;
use GaragePro\Core\Response;

/**
 * LinkController — Zoek, koppel en ontkoppel entiteiten.
 */
class LinkController extends Controller
{
    private const ALLOWED_TYPES = ['invoice', 'planning', 'order'];

    /**
     * GET /api/v1/link/unlinked
     */
    public function unlinked(): Response
    {
        try {
            $this->requirePermission('workorder', 'index');

            $invoices = Database::fetchAll(
                "SELECT i.id, i.invoice_number, i.customer_id, c.name AS customer_name,
                        i.total AS total_amount, i.issue_date, i.payment_status, i.type
                 FROM invoices i
                 LEFT JOIN customers c ON c.id = i.customer_id
                 WHERE i.workorder_id IS NULL AND i.deleted_at IS NULL
                 ORDER BY i.issue_date DESC"
            );

            $planning = Database::fetchAll(
                "SELECT p.id, p.title, p.description, p.date, p.start_time, p.end_time,
                        p.employee_name, p.status
                 FROM planning_items p
                 WHERE p.workorder_id IS NULL
                 ORDER BY p.date DESC"
            );

            $orders = Database::fetchAll(
                "SELECT o.id, o.order_number, o.supplier_id, o.supplier_reference,
                        o.total_price, o.status, o.ordered_at,
                        s.name AS supplier_name
                 FROM orders o
                 LEFT JOIN suppliers s ON s.id = o.supplier_id
                 WHERE o.workorder_id IS NULL AND o.deleted_at IS NULL
                 ORDER BY o.ordered_at DESC"
            );

            return $this->success([
                'invoices' => ['count' => count($invoices), 'items' => $invoices],
                'planning' => ['count' => count($planning), 'items' => $planning],
                'orders'   => ['count' => count($orders), 'items' => $orders],
                'total_unlinked' => count($invoices) + count($planning) + count($orders),
            ]);
        } catch (\Exception $e) {
            $this->getLogger()->error('Link unlinked error', ['error' => $e->getMessage()]);
            return $this->error('Fout bij ophalen ongelinkte data', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * GET /api/v1/link/search/workorders?q=
     */
    public function searchWorkorders(): Response
    {
        try {
            $this->requirePermission('workorder', 'index');
            $q = trim($this->getRequest()->getQuery('q', ''));
            if (strlen($q) < 2) {
                return $this->error('Zoekopdracht te kort (min 2 tekens)', 'VALIDATION_ERROR', [], 400);
            }
            $like = '%' . $q . '%';
            $workorders = Database::fetchAll(
                "SELECT id, workorder_number, customer_id, customer_name,
                        vehicle_id, vehicle_info, status, description,
                        start_date, planned_date
                 FROM workorders
                 WHERE (workorder_number LIKE ? OR customer_name LIKE ?
                        OR vehicle_info LIKE ? OR description LIKE ?)
                 ORDER BY id DESC LIMIT 20",
                [$like, $like, $like, $like]
            );
            return $this->success($workorders);
        } catch (\Exception $e) {
            return $this->error('Zoekfout', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * GET /api/v1/link/search/customers?q=
     */
    public function searchCustomers(): Response
    {
        try {
            $this->requirePermission('customer', 'index');
            $q = trim($this->getRequest()->getQuery('q', ''));
            if (strlen($q) < 2) {
                return $this->error('Zoekopdracht te kort', 'VALIDATION_ERROR', [], 400);
            }
            $like = '%' . $q . '%';
            $customers = Database::fetchAll(
                "SELECT id, name, email, vat_number FROM customers
                 WHERE (name LIKE ? OR email LIKE ? OR vat_number LIKE ?)
                 ORDER BY name LIMIT 20",
                [$like, $like, $like]
            );
            return $this->success($customers);
        } catch (\Exception $e) {
            return $this->error('Zoekfout', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * GET /api/v1/link/search/vehicles?q=
     */
    public function searchVehicles(): Response
    {
        try {
            $this->requirePermission('vehicle', 'index');
            $q = trim($this->getRequest()->getQuery('q', ''));
            if (strlen($q) < 2) {
                return $this->error('Zoekopdracht te kort', 'VALIDATION_ERROR', [], 400);
            }
            $like = '%' . $q . '%';
            $vehicles = Database::fetchAll(
                "SELECT v.id, v.license_plate, v.vin, v.make, v.model, v.year,
                        v.customer_id, c.name AS customer_name
                 FROM vehicles v
                 LEFT JOIN customers c ON c.id = v.customer_id
                 WHERE (v.license_plate LIKE ? OR v.vin LIKE ?
                        OR v.make LIKE ? OR v.model LIKE ? OR c.name LIKE ?)
                 ORDER BY v.license_plate LIMIT 20",
                [$like, $like, $like, $like, $like]
            );
            return $this->success($vehicles);
        } catch (\Exception $e) {
            return $this->error('Zoekfout', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * GET /api/v1/link/suggestions/{type}/{id}
     */
    public function suggestions(string $type, int $id): Response
    {
        try {
            $this->requirePermission('workorder', 'index');
            if (!in_array($type, self::ALLOWED_TYPES, true)) {
                return $this->error('Ongeldig type: ' . $type, 'VALIDATION_ERROR', [], 400);
            }

            $suggestions = match ($type) {
                'invoice'  => $this->suggestForInvoice($id),
                'planning' => $this->suggestForPlanning($id),
                'order'    => $this->suggestForOrder($id),
            };

            usort($suggestions, fn($a, $b) => ($b['match_score'] ?? 0) <=> ($a['match_score'] ?? 0));
            return $this->success($suggestions);
        } catch (\Exception $e) {
            return $this->error('Suggestie fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    private function suggestForInvoice(int $invoiceId): array
    {
        $invoice = Database::fetchOne(
            "SELECT i.id, i.invoice_number, i.customer_id, c.name AS customer_name, i.issue_date FROM invoices i LEFT JOIN customers c ON c.id = i.customer_id WHERE i.id = ?",
            [$invoiceId]
        );
        if (!$invoice) {
            return [];
        }
        $suggestions = [];

        if ($invoice['customer_id']) {
            $wos = Database::fetchAll(
                "SELECT id, workorder_number, customer_name, vehicle_info, status, start_date
                 FROM workorders WHERE customer_id = ? ORDER BY id DESC LIMIT 10",
                [$invoice['customer_id']]
            );
            foreach ($wos as $wo) {
                $wo['match_score'] = 90;
                $wo['match_reason'] = 'Zelfde klant';
                $suggestions[] = $wo;
            }
        }

        if ($invoice['customer_name']) {
            $like = '%' . $invoice['customer_name'] . '%';
            $wos = Database::fetchAll(
                "SELECT id, workorder_number, customer_name, vehicle_info, status, start_date
                 FROM workorders WHERE customer_name LIKE ? ORDER BY id DESC LIMIT 5",
                [$like]
            );
            foreach ($wos as $wo) {
                if (!$this->inList($suggestions, $wo['id'])) {
                    $wo['match_score'] = 70;
                    $wo['match_reason'] = 'Naam match';
                    $suggestions[] = $wo;
                }
            }
        }

        return $suggestions;
    }

    private function suggestForPlanning(int $planningId): array
    {
        $item = Database::fetchOne(
            "SELECT id, title, description, date FROM planning_items WHERE id = ?",
            [$planningId]
        );
        if (!$item) {
            return [];
        }
        $suggestions = [];
        $text = strtolower(($item['title'] ?? '') . ' ' . ($item['description'] ?? ''));

        if (preg_match('/\d-[a-z]{3}-\d{3}/i', $text, $m)) {
            $plate = strtoupper($m[0]);
            $wos = Database::fetchAll(
                "SELECT w.id, w.workorder_number, w.customer_name, w.vehicle_info, w.status
                 FROM workorders w JOIN vehicles v ON v.id = w.vehicle_id
                 WHERE v.license_plate = ? ORDER BY w.id DESC LIMIT 5",
                [$plate]
            );
            foreach ($wos as $wo) {
                $wo['match_score'] = 95;
                $wo['match_reason'] = 'Nummerplaat in planning';
                $suggestions[] = $wo;
            }
        }

        if ($item['date']) {
            $wos = Database::fetchAll(
                "SELECT id, workorder_number, customer_name, vehicle_info, status
                 FROM workorders WHERE planned_date = ? OR DATE(start_date) = ? LIMIT 5",
                [$item['date'], $item['date']]
            );
            foreach ($wos as $wo) {
                if (!$this->inList($suggestions, $wo['id'])) {
                    $wo['match_score'] = 60;
                    $wo['match_reason'] = 'Zelfde datum';
                    $suggestions[] = $wo;
                }
            }
        }
        return $suggestions;
    }

    private function suggestForOrder(int $orderId): array
    {
        $order = Database::fetchOne(
            "SELECT o.id, o.order_number, o.supplier_id, o.ordered_at, s.name AS supplier_name
             FROM orders o LEFT JOIN suppliers s ON s.id = o.supplier_id WHERE o.id = ?",
            [$orderId]
        );
        if (!$order) {
            return [];
        }
        $suggestions = [];

        if ($order['supplier_id']) {
            $linked = Database::fetchAll(
                "SELECT DISTINCT w.id, w.workorder_number, w.customer_name, w.vehicle_info, w.status
                 FROM orders o JOIN workorders w ON w.id = o.workorder_id
                 WHERE o.supplier_id = ? AND o.workorder_id IS NOT NULL
                 ORDER BY w.id DESC LIMIT 5",
                [$order['supplier_id']]
            );
            foreach ($linked as $wo) {
                $wo['match_score'] = 50;
                $wo['match_reason'] = 'Zelfde leverancier';
                $suggestions[] = $wo;
            }
        }

        if ($order['ordered_at']) {
            $wos = Database::fetchAll(
                "SELECT id, workorder_number, customer_name, vehicle_info, status
                 FROM workorders WHERE ABS(DATEDIFF(start_date, ?)) <= 7
                 ORDER BY ABS(DATEDIFF(start_date, ?)) LIMIT 5",
                [$order['ordered_at'], $order['ordered_at']]
            );
            foreach ($wos as $wo) {
                if (!$this->inList($suggestions, $wo['id'])) {
                    $wo['match_score'] = 40;
                    $wo['match_reason'] = 'Zelfde periode';
                    $suggestions[] = $wo;
                }
            }
        }
        return $suggestions;
    }

    private function inList(array $list, int $id): bool
    {
        foreach ($list as $item) {
            if (($item['id'] ?? null) === $id) {
                return true;
            }
        }
        return false;
    }

    /**
     * POST /api/v1/link/connect
     * Body: { "type": "invoice|planning|order", "id": 123, "workorder_id": 456 }
     */
    public function connect(): Response
    {
        try {
            $this->requirePermission('workorder', 'update');
            $data = $this->getRequest()->getJson();
            $type = $data['type'] ?? '';
            $id = (int)($data['id'] ?? 0);
            $workorderId = (int)($data['workorder_id'] ?? 0);

            if (!in_array($type, self::ALLOWED_TYPES) || !$id || !$workorderId) {
                return $this->error('type, id en workorder_id zijn verplicht', 'VALIDATION_ERROR', [], 400);
            }

            $wo = Database::fetchOne("SELECT id FROM workorders WHERE id = ?", [$workorderId]);
            if (!$wo) {
                return $this->notFound('Werkbon niet gevonden');
            }

            $table = $this->getTable($type);
            $stmt = Database::execute(
                "UPDATE {$table} SET workorder_id = ? WHERE id = ?",
                [$workorderId, $id]
            );
            if ($stmt->rowCount() === 0) {
                return $this->notFound(ucfirst($type) . ' niet gevonden');
            }

            $this->getLogger()->info('Entity linked', ['type' => $type, 'id' => $id, 'workorder_id' => $workorderId]);

            return $this->success([
                'message' => ucfirst($type) . ' gekoppeld aan werkbon ' . $workorderId,
                'type' => $type, 'id' => $id, 'workorder_id' => $workorderId,
            ]);
        } catch (\Exception $e) {
            return $this->error('Koppelfout', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * POST /api/v1/link/disconnect
     * Body: { "type": "invoice|planning|order", "id": 123 }
     */
    public function disconnect(): Response
    {
        try {
            $this->requirePermission('workorder', 'update');
            $data = $this->getRequest()->getJson();
            $type = $data['type'] ?? '';
            $id = (int)($data['id'] ?? 0);

            if (!in_array($type, self::ALLOWED_TYPES) || !$id) {
                return $this->error('type en id zijn verplicht', 'VALIDATION_ERROR', [], 400);
            }

            $table = $this->getTable($type);
            $stmt = Database::execute("UPDATE {$table} SET workorder_id = NULL WHERE id = ?", [$id]);
            if ($stmt->rowCount() === 0) {
                return $this->notFound(ucfirst($type) . ' niet gevonden');
            }

            $this->getLogger()->info('Entity unlinked', ['type' => $type, 'id' => $id]);
            return $this->success(['message' => ucfirst($type) . ' ontkoppeld', 'type' => $type, 'id' => $id]);
        } catch (\Exception $e) {
            return $this->error('Ontkoppelfout', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * POST /api/v1/link/bulk-connect
     * Body: { "type": "invoice", "ids": [1,2,3], "workorder_id": 456 }
     */
    public function bulkConnect(): Response
    {
        try {
            $this->requirePermission('workorder', 'update');
            $data = $this->getRequest()->getJson();
            $type = $data['type'] ?? '';
            $ids = $data['ids'] ?? [];
            $workorderId = (int)($data['workorder_id'] ?? 0);

            if (!in_array($type, self::ALLOWED_TYPES) || empty($ids) || !$workorderId) {
                return $this->error('type, ids[] en workorder_id zijn verplicht', 'VALIDATION_ERROR', [], 400);
            }

            $wo = Database::fetchOne("SELECT id FROM workorders WHERE id = ?", [$workorderId]);
            if (!$wo) {
                return $this->notFound('Werkbon niet gevonden');
            }

            $table = $this->getTable($type);
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $params = array_merge([$workorderId], array_map('intval', $ids));
            $stmt = Database::execute(
                "UPDATE {$table} SET workorder_id = ? WHERE id IN ({$placeholders})",
                $params
            );
            $affected = $stmt->rowCount();

            $this->getLogger()->info('Bulk link', ['type' => $type, 'count' => $affected, 'workorder_id' => $workorderId]);
            return $this->success(['message' => $affected . ' ' . $type . '(s) gekoppeld', 'linked' => $affected]);
        } catch (\Exception $e) {
            return $this->error('Bulk koppelfout', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * POST /api/v1/link/auto-match
     * Body: { "execute": false } → preview, { "execute": true } → uitvoeren
     */
    public function autoMatch(): Response
    {
        try {
            $this->requirePermission('workorder', 'update');
            $data = $this->getRequest()->getJson();
            $execute = (bool)($data['execute'] ?? false);

            $results = [
                'mode'     => $execute ? 'execute' : 'preview',
                'invoices' => $this->autoMatchInvoices($execute),
                'planning' => $this->autoMatchPlanning($execute),
                'orders'   => $this->autoMatchOrders($execute),
            ];
            $results['total_matched'] = count($results['invoices']) + count($results['planning']) + count($results['orders']);

            return $this->success($results);
        } catch (\Exception $e) {
            $this->getLogger()->error('Auto-match error', ['error' => $e->getMessage()]);
            return $this->error('Auto-match fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    private function autoMatchInvoices(bool $execute): array
    {
        $matches = [];
        $invoices = Database::fetchAll(
            "SELECT i.id, i.invoice_number, i.customer_id, c.name AS customer_name FROM invoices i LEFT JOIN customers c ON c.id = i.customer_id WHERE i.workorder_id IS NULL AND i.deleted_at IS NULL"
        );
        foreach ($invoices as $inv) {
            $woId = null;
            $method = null;
            if ($inv['customer_id']) {
                $wo = Database::fetchOne("SELECT id FROM workorders WHERE customer_id = ? ORDER BY id DESC LIMIT 1", [$inv['customer_id']]);
                if ($wo) {
                    $woId = $wo['id'];
                    $method = 'customer_id';
                }
            }
            if ($woId) {
                $m = ['invoice_id' => $inv['id'], 'invoice_number' => $inv['invoice_number'], 'workorder_id' => $woId, 'method' => $method];
                if ($execute) {
                    Database::execute("UPDATE invoices SET workorder_id = ? WHERE id = ? AND workorder_id IS NULL", [$woId, $inv['id']]);
                    $m['updated'] = true;
                }
                $matches[] = $m;
            }
        }
        return $matches;
    }

    private function autoMatchPlanning(bool $execute): array
    {
        $matches = [];
        $items = Database::fetchAll("SELECT id, title, description, date FROM planning_items WHERE workorder_id IS NULL");
        foreach ($items as $item) {
            $woId = null;
            $method = null;
            $text = strtolower(($item['title'] ?? '') . ' ' . ($item['description'] ?? ''));
            if (preg_match('/\d-[a-z]{3}-\d{3}/i', $text, $pm)) {
                $plate = strtoupper($pm[0]);
                $wo = Database::fetchOne(
                    "SELECT w.id FROM workorders w JOIN vehicles v ON v.id = w.vehicle_id WHERE v.license_plate = ? ORDER BY w.id DESC LIMIT 1",
                    [$plate]
                );
                if ($wo) {
                    $woId = $wo['id'];
                    $method = 'nummerplaat';
                }
            }
            if ($woId) {
                $m = ['planning_id' => $item['id'], 'title' => $item['title'], 'workorder_id' => $woId, 'method' => $method];
                if ($execute) {
                    Database::execute("UPDATE planning_items SET workorder_id = ? WHERE id = ? AND workorder_id IS NULL", [$woId, $item['id']]);
                    $m['updated'] = true;
                }
                $matches[] = $m;
            }
        }
        return $matches;
    }

    private function autoMatchOrders(bool $execute): array
    {
        $matches = [];
        $orders = Database::fetchAll("SELECT id, order_number, supplier_id FROM orders WHERE workorder_id IS NULL AND deleted_at IS NULL");
        foreach ($orders as $ord) {
            $woId = null;
            $method = null;
            if ($ord['supplier_id']) {
                $linked = Database::fetchOne(
                    "SELECT DISTINCT workorder_id FROM orders WHERE supplier_id = ? AND workorder_id IS NOT NULL ORDER BY id DESC LIMIT 1",
                    [$ord['supplier_id']]
                );
                if ($linked) {
                    $woId = $linked['workorder_id'];
                    $method = 'supplier_linked';
                }
            }
            if ($woId) {
                $m = ['order_id' => $ord['id'], 'order_number' => $ord['order_number'], 'workorder_id' => $woId, 'method' => $method];
                if ($execute) {
                    Database::execute("UPDATE orders SET workorder_id = ? WHERE id = ? AND workorder_id IS NULL", [$woId, $ord['id']]);
                    $m['updated'] = true;
                }
                $matches[] = $m;
            }
        }
        return $matches;
    }

    private function getTable(string $type): string
    {
        return match ($type) {
            'invoice'  => 'invoices',
            'planning' => 'planning_items',
            'order'    => 'orders',
            default    => 'invoices',
        };
    }
}
