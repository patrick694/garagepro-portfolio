<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Config\Permissions;
use GaragePro\Core\Controller;
use GaragePro\Core\Database;
use GaragePro\Core\Response;
use GaragePro\Utils\SecurityHelper;

/**
 * CrossReferenceController — bidirectional navigation hub.
 *
 * Returns ALL linked entities for any given entity.
 * Used by the frontend for quick navigation in both directions.
 */
class CrossReferenceController extends Controller
{
    /**
     * GET /api/v1/cross-reference/workorder/{id}
     * All entities linked to a workorder.
     */
    public function workorder(int $id): Response
    {
        try {
            $auth = $this->requirePermission('workorder', 'show');

            $wo = Database::fetchOne(
                "SELECT id, workorder_number, customer_id, customer_name, vehicle_id, vehicle_info,
                        status, priority, description, assigned_to, monteur_name,
                        planned_date, expected_completion, total_cost
                 FROM workorders WHERE id = ?",
                [$id]
            );

            if (!$wo) {
                return $this->notFound('Werkorder niet gevonden');
            }

            $result = ['workorder' => $wo];

            // Customer
            if (!empty($wo['customer_id'])) {
                $result['customer'] = Database::fetchOne(
                    "SELECT id, name, first_name, company_name, email, phone, address, city, postal_code, vat_number
                     FROM customers WHERE id = ?",
                    [$wo['customer_id']]
                );
            }

            // Vehicle
            if (!empty($wo['vehicle_id'])) {
                $result['vehicle'] = Database::fetchOne(
                    "SELECT id, license_plate, vin, make, model, year, fuel_type, mileage, color
                     FROM vehicles WHERE id = ?",
                    [$wo['vehicle_id']]
                );
            }

            // Planning items
            $result['planning_items'] = Database::fetchAll(
                "SELECT id, employee_id, employee_name, date, start_time, end_time, status, title, color
                 FROM planning_items WHERE workorder_id = ? ORDER BY date DESC LIMIT 100",
                [$id]
            );

            // Invoices
            $result['invoices'] = Database::fetchAll(
                "SELECT id, invoice_number, type, total AS total_amount, payment_status, issue_date, due_date
                 FROM invoices WHERE workorder_id = ? ORDER BY id DESC LIMIT 100",
                [$id]
            );

            // Orders (bestellingen)
            $result['orders'] = Database::fetchAll(
                "SELECT o.id, o.order_number, o.supplier_id, s.name AS supplier_name,
                        o.status, o.total_price, o.created_at AS order_date
                 FROM orders o LEFT JOIN suppliers s ON s.id = o.supplier_id
                 WHERE o.workorder_id = ? ORDER BY o.id DESC LIMIT 100",
                [$id]
            );

            // Workorder lines
            $result['lines'] = Database::fetchAll(
                "SELECT id, description, quantity, unit_price, total, type
                 FROM workorder_lines WHERE workorder_id = ? ORDER BY id ASC LIMIT 500",
                [$id]
            );

            // Time entries
            $result['time_entries'] = Database::fetchAll(
                "SELECT id, employee_id, employee_name, date, total_hours, description
                 FROM time_entries WHERE workorder_id = ? ORDER BY date DESC LIMIT 100",
                [$id]
            );

            return $this->success($this->gateSections($result, (string) ($auth['role'] ?? ''), ['customer' => 'customer', 'vehicle' => 'vehicle', 'planning_items' => 'planning', 'invoices' => 'invoice', 'orders' => 'order', 'lines' => 'workorder_line', 'time_entries' => 'time_entry']));
        } catch (
            \GaragePro\Exceptions\AuthorizationException
            | \GaragePro\Exceptions\AuthenticationException $e
        ) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * GET /api/v1/cross-reference/vehicle/{id}
     * All entities linked to a vehicle.
     */
    public function vehicle(int $id): Response
    {
        try {
            $auth = $this->requirePermission('vehicle', 'show');

            $veh = Database::fetchOne(
                "SELECT id, customer_id, license_plate, vin, make, model, year,
                        fuel_type, mileage, color, notes
                 FROM vehicles WHERE id = ?",
                [$id]
            );

            if (!$veh) {
                return $this->notFound('Voertuig niet gevonden');
            }

            $result = ['vehicle' => $veh];

            // Owner
            if (!empty($veh['customer_id'])) {
                $result['customer'] = Database::fetchOne(
                    "SELECT id, name, first_name, company_name, email, phone, address, city, postal_code
                     FROM customers WHERE id = ?",
                    [$veh['customer_id']]
                );
            }

            // Workorders
            $result['workorders'] = Database::fetchAll(
                "SELECT id, workorder_number, status, priority, description,
                        assigned_to, monteur_name, planned_date, total_cost, created_at
                 FROM workorders WHERE vehicle_id = ? ORDER BY id DESC LIMIT 100",
                [$id]
            );

            // Invoices via workorders
            $result['invoices'] = Database::fetchAll(
                "SELECT i.id, i.invoice_number, i.type, i.total AS total_amount, i.payment_status,
                        i.issue_date, i.workorder_id, w.workorder_number
                 FROM invoices i JOIN workorders w ON w.id = i.workorder_id
                 WHERE w.vehicle_id = ? ORDER BY i.id DESC LIMIT 100",
                [$id]
            );

            // Planning items via workorders
            $result['planning_items'] = Database::fetchAll(
                "SELECT p.id, p.title, p.employee_name, p.date, p.start_time, p.end_time,
                        p.status, p.workorder_id, w.workorder_number
                 FROM planning_items p JOIN workorders w ON w.id = p.workorder_id
                 WHERE w.vehicle_id = ? ORDER BY p.date DESC LIMIT 100",
                [$id]
            );

            // Car-Pass
            $result['carpass_observations'] = Database::fetchAll(
                "SELECT id, odometer_reading_date, odometer_reading, observation_type, workorder_id, status
                 FROM carpass_observations WHERE vehicle_id = ? ORDER BY odometer_reading_date DESC LIMIT 20",
                [$id]
            );

            return $this->success($this->gateSections($result, (string) ($auth['role'] ?? ''), ['customer' => 'customer', 'workorders' => 'workorder', 'invoices' => 'invoice', 'planning_items' => 'planning', 'carpass_observations' => 'carpass']));
        } catch (
            \GaragePro\Exceptions\AuthorizationException
            | \GaragePro\Exceptions\AuthenticationException $e
        ) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * GET /api/v1/cross-reference/planning/{id}
     * All entities linked to a planning item.
     */
    public function planning(int $id): Response
    {
        try {
            $auth = $this->requirePermission('planning', 'show');

            $plan = Database::fetchOne(
                "SELECT * FROM planning_items WHERE id = ?",
                [$id]
            );

            if (!$plan) {
                return $this->notFound('Planning item niet gevonden');
            }

            $result = ['planning_item' => $plan];

            if (!empty($plan['workorder_id'])) {
                $wo = Database::fetchOne(
                    "SELECT id, workorder_number, customer_id, customer_name, vehicle_id, vehicle_info,
                            status, priority, description, planned_date, total_cost
                     FROM workorders WHERE id = ?",
                    [$plan['workorder_id']]
                );
                $result['workorder'] = $wo;

                if ($wo && !empty($wo['customer_id'])) {
                    $result['customer'] = Database::fetchOne(
                        "SELECT id, name, first_name, company_name, email, phone
                         FROM customers WHERE id = ?",
                        [$wo['customer_id']]
                    );
                }

                if ($wo && !empty($wo['vehicle_id'])) {
                    $result['vehicle'] = Database::fetchOne(
                        "SELECT id, license_plate, vin, make, model, year, fuel_type, mileage
                         FROM vehicles WHERE id = ?",
                        [$wo['vehicle_id']]
                    );
                }

                $result['invoices'] = Database::fetchAll(
                    "SELECT id, invoice_number, type, total AS total_amount, payment_status, issue_date
                     FROM invoices WHERE workorder_id = ? ORDER BY id DESC LIMIT 100",
                    [$plan['workorder_id']]
                );

                $result['orders'] = Database::fetchAll(
                    "SELECT o.id, o.order_number, s.name AS supplier_name, o.status, o.total_price
                     FROM orders o LEFT JOIN suppliers s ON s.id = o.supplier_id
                     WHERE o.workorder_id = ? ORDER BY o.id DESC LIMIT 100",
                    [$plan['workorder_id']]
                );
            }

            return $this->success($this->gateSections($result, (string) ($auth['role'] ?? ''), ['workorder' => 'workorder', 'customer' => 'customer', 'vehicle' => 'vehicle', 'invoices' => 'invoice', 'orders' => 'order']));
        } catch (
            \GaragePro\Exceptions\AuthorizationException
            | \GaragePro\Exceptions\AuthenticationException $e
        ) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * GET /api/v1/cross-reference/invoice/{id}
     * All entities linked to an invoice.
     */
    public function invoice(int $id): Response
    {
        try {
            $auth = $this->requirePermission('invoice', 'show');

            $inv = Database::fetchOne(
                "SELECT id, invoice_number, type, customer_id, (SELECT name FROM customers WHERE id = invoices.customer_id) AS customer_name, workorder_id,
                        subtotal, vat_amount, total AS total_amount, payment_status, issue_date, due_date
                 FROM invoices WHERE id = ?",
                [$id]
            );

            if (!$inv) {
                return $this->notFound('Factuur niet gevonden');
            }

            $result = ['invoice' => $inv];

            // Customer
            if (!empty($inv['customer_id'])) {
                $result['customer'] = Database::fetchOne(
                    "SELECT id, name, first_name, company_name, email, phone, address, city, postal_code, vat_number
                     FROM customers WHERE id = ?",
                    [$inv['customer_id']]
                );
            }

            // Workorder
            if (!empty($inv['workorder_id'])) {
                $wo = Database::fetchOne(
                    "SELECT id, workorder_number, status, vehicle_id, vehicle_info,
                            assigned_to, monteur_name, planned_date, total_cost
                     FROM workorders WHERE id = ?",
                    [$inv['workorder_id']]
                );
                $result['workorder'] = $wo;

                if ($wo && !empty($wo['vehicle_id'])) {
                    $result['vehicle'] = Database::fetchOne(
                        "SELECT id, license_plate, vin, make, model, year, fuel_type, mileage
                         FROM vehicles WHERE id = ?",
                        [$wo['vehicle_id']]
                    );
                }

                $result['planning_item'] = Database::fetchOne(
                    "SELECT id, employee_name, date, start_time, end_time, status, title
                     FROM planning_items WHERE workorder_id = ? LIMIT 1",
                    [$inv['workorder_id']]
                );
            }

            // Lines
            $result['lines'] = Database::fetchAll(
                "SELECT id, description, quantity, unit_price, vat_percentage, vat_amount, total
                 FROM invoice_lines WHERE invoice_id = ? ORDER BY id ASC LIMIT 500",
                [$id]
            );

            return $this->success($this->gateSections($result, (string) ($auth['role'] ?? ''), ['customer' => 'customer', 'workorder' => 'workorder', 'vehicle' => 'vehicle', 'planning_item' => 'planning', 'lines' => 'invoice_line']));
        } catch (
            \GaragePro\Exceptions\AuthorizationException
            | \GaragePro\Exceptions\AuthenticationException $e
        ) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * GET /api/v1/cross-reference/customer/{id}
     * All entities linked to a customer.
     */
    public function customer(int $id): Response
    {
        try {
            $auth = $this->requirePermission('customer', 'show');

            $cust = Database::fetchOne(
                "SELECT id, name, first_name, company_name, email, phone, address, city, postal_code, vat_number
                 FROM customers WHERE id = ?",
                [$id]
            );

            if (!$cust) {
                return $this->notFound('Klant niet gevonden');
            }

            $result = ['customer' => $cust];

            $result['vehicles'] = Database::fetchAll(
                "SELECT id, license_plate, make, model, year, fuel_type, mileage
                 FROM vehicles WHERE customer_id = ? AND is_active = 1 ORDER BY id DESC",
                [$id]
            );

            $result['workorders'] = Database::fetchAll(
                "SELECT id, workorder_number, vehicle_id, vehicle_info, status, priority,
                        description, monteur_name, planned_date, total_cost, created_at
                 FROM workorders WHERE customer_id = ? ORDER BY id DESC LIMIT 30",
                [$id]
            );

            $result['invoices'] = Database::fetchAll(
                "SELECT id, invoice_number, type, total AS total_amount, payment_status, issue_date, due_date
                 FROM invoices WHERE customer_id = ? ORDER BY id DESC LIMIT 30",
                [$id]
            );

            $result['planning_items'] = Database::fetchAll(
                "SELECT p.id, p.title, p.employee_name, p.date, p.start_time, p.end_time,
                        p.status, p.workorder_id, w.workorder_number
                 FROM planning_items p
                 JOIN workorders w ON w.id = p.workorder_id
                 WHERE w.customer_id = ? ORDER BY p.date DESC LIMIT 30",
                [$id]
            );

            $result['orders'] = Database::fetchAll(
                "SELECT o.id, o.order_number, s.name AS supplier_name, o.status,
                        o.total_price, o.workorder_id, w.workorder_number
                 FROM orders o
                 LEFT JOIN suppliers s ON s.id = o.supplier_id
                 LEFT JOIN workorders w ON w.id = o.workorder_id
                 WHERE w.customer_id = ? ORDER BY o.id DESC LIMIT 30",
                [$id]
            );

            $result['contracts'] = Database::fetchAll(
                "SELECT id, contract_number, type, start_date, end_date, status, amount
                 FROM contracts WHERE customer_id = ? ORDER BY id DESC LIMIT 100",
                [$id]
            );

            // Summary counts
            $result['summary'] = [
                'vehicles' => count($result['vehicles']),
                'workorders' => count($result['workorders']),
                'invoices' => count($result['invoices']),
                'planning_items' => count($result['planning_items']),
                'orders' => count($result['orders']),
                'contracts' => count($result['contracts']),
            ];

            return $this->success($this->gateSections($result, (string) ($auth['role'] ?? ''), ['vehicles' => 'vehicle', 'workorders' => 'workorder', 'invoices' => 'invoice', 'planning_items' => 'planning', 'orders' => 'order', 'contracts' => 'contract']));
        } catch (
            \GaragePro\Exceptions\AuthorizationException
            | \GaragePro\Exceptions\AuthenticationException $e
        ) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * GET /api/v1/cross-reference/search?q=...
     * Universal search across all entities.
     */
    public function search(): Response
    {
        try {
            $auth = $this->requirePermission('customer', 'index');
            $q = $this->getRequest()->getQuery('q', '');

            if (!is_string($q) || strlen(trim($q)) < 2) {
                return $this->error('Zoekterm moet minimaal 2 tekens bevatten', 'VALIDATION_ERROR', [], 422);
            }
            $q = substr(trim($q), 0, 100);

            // % en _ in de zoekterm zijn letterlijk, geen wildcards
            $like = '%' . SecurityHelper::escapeSqlLike($q) . '%';

            $results = [];

            // Customers
            $results['customers'] = Database::fetchAll(
                "SELECT id, name, company_name, email, phone FROM customers
                 WHERE (name LIKE ? OR company_name LIKE ? OR email LIKE ? OR phone LIKE ?) AND is_active = 1
                 LIMIT 5",
                [$like, $like, $like, $like]
            );

            // Vehicles
            $results['vehicles'] = Database::fetchAll(
                "SELECT id, license_plate, make, model, customer_id FROM vehicles
                 WHERE (license_plate LIKE ? OR vin LIKE ? OR make LIKE ? OR model LIKE ?) AND is_active = 1
                 LIMIT 5",
                [$like, $like, $like, $like]
            );

            // Workorders
            $results['workorders'] = Database::fetchAll(
                "SELECT id, workorder_number, customer_name, vehicle_info, status FROM workorders
                 WHERE workorder_number LIKE ? OR customer_name LIKE ? OR description LIKE ?
                 LIMIT 5",
                [$like, $like, $like]
            );

            // Invoices
            $results['invoices'] = Database::fetchAll(
                "SELECT id, invoice_number, (SELECT name FROM customers WHERE id = invoices.customer_id) AS customer_name, type, total AS total_amount, payment_status FROM invoices
                 WHERE invoice_number LIKE ? OR (SELECT name FROM customers WHERE id = invoices.customer_id) LIKE ?
                 LIMIT 5",
                [$like, $like]
            );

            // Orders
            $results['orders'] = Database::fetchAll(
                "SELECT o.id, o.order_number, s.name AS supplier_name, o.status
                 FROM orders o LEFT JOIN suppliers s ON s.id = o.supplier_id
                 WHERE o.order_number LIKE ? OR o.supplier_reference LIKE ?
                 LIMIT 5",
                [$like, $like]
            );

            $results = $this->gateSections($results, (string) ($auth['role'] ?? ''), [
                'customers' => 'customer', 'vehicles' => 'vehicle',
                'workorders' => 'workorder', 'invoices' => 'invoice', 'orders' => 'order',
            ]);
            $results['total'] = array_sum(array_map('count', $results));

            return $this->success($results);
        } catch (
            \GaragePro\Exceptions\AuthorizationException
            | \GaragePro\Exceptions\AuthenticationException $e
        ) {
            throw $e;
        } catch (\Exception $e) {
            $this->logger->error('Cross-reference search error', ['error' => $e->getMessage()]);
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * GET /api/v1/cross-reference/dashboard
     * Summary counts + recent activity for all entity types.
     */
    public function dashboard(): Response
    {
        try {
            $auth = $this->requirePermission('customer', 'index');

            $counts = [];
            $counts['customers'] = (int)(Database::fetchOne("SELECT COUNT(*) as c FROM customers WHERE is_active = 1")['c'] ?? 0);
            $counts['vehicles'] = (int)(Database::fetchOne("SELECT COUNT(*) as c FROM vehicles WHERE is_active = 1")['c'] ?? 0);
            $counts['workorders_open'] = (int)(Database::fetchOne("SELECT COUNT(*) as c FROM workorders WHERE status IN ('OPEN','IN_PROGRESS','WAITING_PARTS','WAITING_APPROVAL')")['c'] ?? 0);
            $counts['invoices_unpaid'] = (int)(Database::fetchOne("SELECT COUNT(*) as c FROM invoices WHERE payment_status IN ('concept','verstuurd','vervallen')")['c'] ?? 0);
            $counts['orders_pending'] = (int)(Database::fetchOne("SELECT COUNT(*) as c FROM orders WHERE status IN ('PENDING','ORDERED','PARTIALLY_RECEIVED')")['c'] ?? 0);
            $counts['planning_today'] = (int)(Database::fetchOne("SELECT COUNT(*) as c FROM planning_items WHERE date = CURDATE()")['c'] ?? 0);

            // Recent workorders
            $recent_workorders = Database::fetchAll(
                "SELECT id, workorder_number, customer_name, vehicle_info, status, planned_date
                 FROM workorders ORDER BY id DESC LIMIT 5"
            );

            // Today's planning
            $today_planning = Database::fetchAll(
                "SELECT p.id, p.title, p.employee_name, p.start_time, p.end_time, p.status,
                        p.workorder_id, w.workorder_number, w.customer_name, w.vehicle_info
                 FROM planning_items p
                 LEFT JOIN workorders w ON w.id = p.workorder_id
                 WHERE p.date = CURDATE() ORDER BY p.start_time ASC"
            );

            $role = (string) ($auth['role'] ?? '');
            $countResources = [
                'customers' => 'customer', 'vehicles' => 'vehicle',
                'workorders_open' => 'workorder', 'invoices_unpaid' => 'invoice',
                'orders_pending' => 'order', 'planning_today' => 'planning',
            ];
            foreach ($countResources as $key => $resource) {
                if (!Permissions::check($resource, 'index', $role)) {
                    $counts[$key] = 0;
                }
            }
            if (!Permissions::check('workorder', 'index', $role)) {
                $recent_workorders = [];
            }
            if (!Permissions::check('planning', 'index', $role)) {
                $today_planning = [];
            }

            return $this->success([
                'counts' => $counts,
                'recent_workorders' => $recent_workorders,
                'today_planning' => $today_planning,
            ]);
        } catch (
            \GaragePro\Exceptions\AuthorizationException
            | \GaragePro\Exceptions\AuthenticationException $e
        ) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * Leeg de secties waarvoor de rol geen index-permissie heeft.
     * Cross-reference toonde anders bv. factuurbedragen aan een
     * monteur en werkorders aan boekhouding, terwijl de gewone
     * endpoints die rollen daarvoor weigeren. De response-vorm
     * blijft gelijk (lege lijst / null), alleen de data verdwijnt.
     *
     * @param array<string, mixed> $result
     * @param array<string, string> $sectionResources sectie => RBAC-resource
     * @return array<string, mixed>
     */
    private function gateSections(array $result, string $role, array $sectionResources): array
    {
        // Veld-niveau: monteur mag secties zien (customer.index) maar
        // geen contact-PII of bedragen.
        if ($role === 'monteur') {
            $result = $this->stripMonteurFields($result);
        }
        foreach ($sectionResources as $section => $resource) {
            if (!array_key_exists($section, $result)) {
                continue;
            }
            if (!Permissions::check($resource, 'index', $role)) {
                $result[$section] = is_array($result[$section]) && array_is_list($result[$section])
                    ? []
                    : null;
            }
        }
        if (isset($result['summary']) && is_array($result['summary'])) {
            foreach ($result['summary'] as $section => $count) {
                if (isset($result[$section]) && is_array($result[$section])) {
                    $result['summary'][$section] = count($result[$section]);
                }
            }
        }
        return $result;
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private function stripMonteurFields(array $data): array
    {
        $strip = [
            'email', 'phone', 'address', 'city', 'postal_code',
            'vat_number', 'total', 'total_amount', 'total_cost',
            'estimated_cost', 'actual_cost', 'unit_price',
            'hourly_rate', 'purchase_price', 'unit_cost', 'iban',
        ];
        foreach ($data as $key => $value) {
            if (in_array($key, $strip, true)) {
                unset($data[$key]);
            } elseif (is_array($value)) {
                $data[$key] = $this->stripMonteurFields($value);
            }
        }
        return $data;
    }
}
