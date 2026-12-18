<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\Response;
use GaragePro\Core\Database;
use GaragePro\Config\Permissions;
use GaragePro\Utils\SecurityHelper;

class SearchController extends Controller
{
    public function search(): Response
    {
        try {
            $payload = $this->requirePermission('search', 'index');
            $role = (string) ($payload['role'] ?? '');

            $query = $this->getRequest()->getQuery('query') ?? $this->getRequest()->getQuery('q');
            $limitRaw = $this->getRequest()->getQuery('limit') ?? 10;
            $limit = is_numeric($limitRaw) ? max(1, min(20, (int) $limitRaw)) : 10;

            if (!is_string($query) || strlen(trim($query)) < 2) {
                return $this->error('Zoektekst moet minimaal 2 tekens bevatten', 'VALIDATION_ERROR', [], 422);
            }

            $query = substr(trim($query), 0, 100);

            // Rolgrenzen: alleen categorieen waarvoor de rol ook de
            // bijbehorende index-permissie heeft (monteur geen facturen,
            // boekhouding geen werkorders/orders/voertuigen).
            $results = [
                'query' => $query,
                'results' => [
                    'customers' => $this->can($role, 'customer')
                        ? $this->searchCustomers($query, $limit) : [],
                    'workorders' => $this->can($role, 'workorder')
                        ? $this->searchWorkorders($query, $limit) : [],
                    'orders' => $this->can($role, 'order')
                        ? $this->searchOrders($query, $limit) : [],
                    'invoices' => $this->can($role, 'invoice')
                        ? $this->searchInvoices($query, $limit) : [],
                    'vehicles' => $this->can($role, 'vehicle')
                        ? $this->searchVehicles($query, $limit) : [],
                ],
                'total_results' => 0,
            ];

            foreach ($results['results'] as $items) {
                $results['total_results'] += count($items);
            }

            return $this->success($results);
        } catch (\Exception $e) {
            return $this->handleInternalError('Search error', $e);
        }
    }

    private function can(string $role, string $resource): bool
    {
        return Permissions::check($resource, 'index', $role);
    }

    private function searchCustomers(string $query, int $limit): array
    {
        $like = '%' . SecurityHelper::escapeSqlLike($query) . '%';
        $queryInt = is_numeric($query) ? (int)$query : 0;

        $sql = "SELECT id, COALESCE(company_name, CONCAT(first_name, ' ', name), name) as display_name,
                       type, email, phone, city, 'klant' as result_type
                FROM customers
                WHERE is_active = 1 AND (id = ? OR name LIKE ? OR company_name LIKE ? OR email LIKE ? OR phone LIKE ?)
                ORDER BY id DESC LIMIT ?";

        return Database::fetchAll($sql, [$queryInt, $like, $like, $like, $like, $limit]);
    }

    private function searchWorkorders(string $query, int $limit): array
    {
        $like = '%' . SecurityHelper::escapeSqlLike($query) . '%';
        $queryInt = is_numeric($query) ? (int)$query : 0;

        // Ook op chassisnummer (deelstring) van het gekoppelde voertuig.
        $sql = "SELECT w.id, w.workorder_number, w.customer_name, w.vehicle_info, w.status,
                       v.vin, v.license_plate, 'werkorder' as result_type
                FROM workorders w
                LEFT JOIN vehicles v ON v.id = w.vehicle_id
                WHERE w.id = ? OR w.workorder_number LIKE ? OR w.customer_name LIKE ?
                   OR v.vin LIKE ? OR v.license_plate LIKE ?
                ORDER BY w.created_at DESC LIMIT ?";

        return Database::fetchAll($sql, [$queryInt, $like, $like, $like, $like, $limit]);
    }

    private function searchOrders(string $query, int $limit): array
    {
        $like = '%' . SecurityHelper::escapeSqlLike($query) . '%';
        $queryInt = is_numeric($query) ? (int)$query : 0;

        $sql = "SELECT o.id, o.order_number, o.supplier_reference, s.name as supplier_name, o.status, 'bestelling' as result_type
                FROM orders o JOIN suppliers s ON o.supplier_id = s.id
                WHERE o.id = ? OR o.order_number LIKE ? OR o.supplier_reference LIKE ?
                ORDER BY o.created_at DESC LIMIT ?";

        return Database::fetchAll($sql, [$queryInt, $like, $like, $limit]);
    }

    private function searchInvoices(string $query, int $limit): array
    {
        $like = '%' . SecurityHelper::escapeSqlLike($query) . '%';
        $queryInt = is_numeric($query) ? (int)$query : 0;

        // Factuur vindbaar op chassisnummer: eigen vin-kolom of via
        // het werkorder-voertuig.
        $sql = "SELECT i.id, i.invoice_number, c.name AS customer_name, i.total AS total_amount,
                       i.payment_status,
                       COALESCE(i.vin, v.vin) AS vin, v.license_plate,
                       'factuur' as result_type
                FROM invoices i
                LEFT JOIN customers c ON c.id = i.customer_id
                LEFT JOIN workorders w ON w.id = i.workorder_id
                LEFT JOIN vehicles v ON v.id = w.vehicle_id
                WHERE i.id = ? OR i.invoice_number LIKE ? OR c.name LIKE ?
                   OR i.vin LIKE ? OR v.vin LIKE ?
                ORDER BY i.issue_date DESC LIMIT ?";

        return Database::fetchAll($sql, [$queryInt, $like, $like, $like, $like, $limit]);
    }

    private function searchVehicles(string $query, int $limit): array
    {
        $like = '%' . SecurityHelper::escapeSqlLike($query) . '%';
        $queryInt = is_numeric($query) ? (int)$query : 0;

        $sql = "SELECT v.id, v.license_plate, v.vin, v.make, v.model,
                       CONCAT(v.make, ' ', v.model) as vehicle_info,
                       c.name as customer_name, 'voertuig' as result_type
                FROM vehicles v LEFT JOIN customers c ON v.customer_id = c.id
                WHERE v.id = ? OR v.license_plate LIKE ? OR v.vin LIKE ?
                   OR v.make LIKE ? OR v.model LIKE ?
                ORDER BY v.id DESC LIMIT ?";

        return Database::fetchAll($sql, [$queryInt, $like, $like, $like, $like, $limit]);
    }

    public function quickSearch(): Response
    {
        try {
            $payload = $this->requirePermission('search', 'index');
            $role = (string) ($payload['role'] ?? '');
            $query = $this->getRequest()->getQuery('query') ?? $this->getRequest()->getQuery('q');

            if (!is_string($query) || strlen(trim($query)) < 2) {
                return $this->success(['results' => []]);
            }

            $query = substr(trim($query), 0, 100);
            $like = '%' . SecurityHelper::escapeSqlLike($query) . '%';
            $queryInt = is_numeric($query) ? (int)$query : 0;
            $limit = 5;

            $results = [];

            if ($this->can($role, 'customer')) {
                $sql = "SELECT id, COALESCE(company_name, name) as label, 'customer' as type FROM customers WHERE is_active = 1 AND (id = ? OR name LIKE ? OR first_name LIKE ? OR company_name LIKE ? OR email LIKE ?) LIMIT ?";
                $results = array_merge($results, Database::fetchAll($sql, [$queryInt, $like, $like, $like, $like, $limit]));
            }

            if ($this->can($role, 'workorder')) {
                $sql = "SELECT id, workorder_number as label, 'workorder' as type FROM workorders WHERE id = ? OR workorder_number LIKE ? LIMIT ?";
                $results = array_merge($results, Database::fetchAll($sql, [$queryInt, $like, $limit]));
            }

            if ($this->can($role, 'invoice')) {
                $sql = "SELECT id, invoice_number as label, 'invoice' as type FROM invoices WHERE id = ? OR invoice_number LIKE ? LIMIT ?";
                $results = array_merge($results, Database::fetchAll($sql, [$queryInt, $like, $limit]));
            }

            if ($this->can($role, 'vehicle')) {
                $sql = "SELECT id, license_plate, vin,
                               CONCAT(license_plate, ' — ', make, ' ', model,
                                      CASE WHEN vin IS NOT NULL AND vin <> ''
                                           THEN CONCAT(' — VIN ', vin) ELSE '' END) as label,
                               'vehicle' as type
                        FROM vehicles
                        WHERE id = ? OR license_plate LIKE ? OR make LIKE ? OR model LIKE ? OR vin LIKE ?
                        LIMIT ?";
                $results = array_merge($results, Database::fetchAll($sql, [$queryInt, $like, $like, $like, $like, $limit]));
            }
            return $this->success(['query' => $query, 'results' => array_slice($results, 0, 20)]);
        } catch (\Exception $e) {
            return $this->handleInternalError('Quick search error', $e);
        }
    }
}
