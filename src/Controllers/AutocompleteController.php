<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\Database;
use GaragePro\Core\Response;
use GaragePro\Utils\SecurityHelper;
use GaragePro\Utils\Vin;

/**
 * AutocompleteController
 *
 * Levert lichtgewicht JSON-arrays voor autocomplete/typeahead-widgets.
 * Alle endpoints accepteren ?q= als zoekterm en geven max. 20 resultaten.
 *
 * Routes (public/index.php):
 *   GET /api/v1/autocomplete/customers
 *   GET /api/v1/autocomplete/vehicles
 *   GET /api/v1/autocomplete/suppliers
 *   GET /api/v1/autocomplete/products
 *   GET /api/v1/autocomplete/employees
 *   GET /api/v1/autocomplete/workorders
 */
class AutocompleteController extends Controller
{
    private const MAX_RESULTS = 20;

    private function getQuery(): string
    {
        return trim((string)$this->getRequest()->getQuery('q', ''));
    }

    private function db(): \PDO
    {
        return Database::getInstance();
    }

    /** GET /api/v1/autocomplete/customers */
    public function customers(): Response
    {
        try {
            $this->requirePermission('customer', 'index');
            $q = $this->getQuery();
            if ($q === '') {
                return $this->success([]);
            }
            $like = '%' . SecurityHelper::escapeSqlLike($q) . '%';
            $stmt = $this->db()->prepare(
                "SELECT id,
                        COALESCE(NULLIF(company_name, ''), CONCAT(COALESCE(first_name,''), ' ', name)) AS label,
                        email,
                        phone
                   FROM customers
                  WHERE is_active = 1
                    AND (name LIKE ? OR first_name LIKE ? OR company_name LIKE ?
                      OR email LIKE ?)
               ORDER BY company_name, name
                  LIMIT ?"
            );
            $stmt->execute([$like, $like, $like, $like, self::MAX_RESULTS]);
            return $this->success($this->filterRowsForRole(
                $stmt->fetchAll(\PDO::FETCH_ASSOC),
                [
                    'email' => ['receptie', 'boekhouding'],
                    'phone' => ['receptie', 'boekhouding'],
                ]
            ));
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError('Autocomplete customers error', $e);
        }
    }

    /** GET /api/v1/autocomplete/vehicles */
    public function vehicles(): Response
    {
        try {
            $this->requirePermission('vehicle', 'index');
            $q = $this->getQuery();
            if ($q === '') {
                return $this->success([]);
            }
            $like = '%' . SecurityHelper::escapeSqlLike($q) . '%';
            $stmt = $this->db()->prepare(
                "SELECT v.id,
                        v.license_plate,
                        CONCAT(v.make, ' ', v.model, ' (', v.license_plate, ')',
                               CASE WHEN v.vin IS NOT NULL AND v.vin <> ''
                                    THEN CONCAT(' — VIN ', v.vin) ELSE '' END) AS label,
                        v.vin,
                        v.customer_id,
                        COALESCE(NULLIF(c.company_name,''), CONCAT(COALESCE(c.first_name,''), ' ', c.name)) AS customer_name
                   FROM vehicles v
              LEFT JOIN customers c ON c.id = v.customer_id
                  WHERE v.license_plate LIKE ? OR v.vin LIKE ?
                     OR v.make LIKE ? OR v.model LIKE ?
               ORDER BY v.license_plate
                  LIMIT ?"
            );
            $stmt->execute([$like, $like, $like, $like, self::MAX_RESULTS]);
            $rows = array_map(
                static fn(array $row): array => Vin::decorate($row),
                $stmt->fetchAll(\PDO::FETCH_ASSOC)
            );
            return $this->success($rows);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError('Autocomplete vehicles error', $e);
        }
    }

    /** GET /api/v1/autocomplete/suppliers */
    public function suppliers(): Response
    {
        try {
            $this->requirePermission('supplier', 'index');
            $q = $this->getQuery();
            if ($q === '') {
                return $this->success([]);
            }
            $like = '%' . SecurityHelper::escapeSqlLike($q) . '%';
            $stmt = $this->db()->prepare(
                "SELECT id, name AS label, email, contact_person, phone
                   FROM suppliers
                  WHERE is_active = 1
                    AND (name LIKE ? OR contact_person LIKE ? OR email LIKE ?)
               ORDER BY name
                  LIMIT ?"
            );
            $stmt->execute([$like, $like, $like, self::MAX_RESULTS]);
            return $this->success($stmt->fetchAll(\PDO::FETCH_ASSOC));
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError('Autocomplete suppliers error', $e);
        }
    }

    /** GET /api/v1/autocomplete/products */
    public function products(): Response
    {
        try {
            $this->requirePermission('stock', 'index');
            $q = $this->getQuery();
            if ($q === '') {
                return $this->success([]);
            }
            $like = '%' . SecurityHelper::escapeSqlLike($q) . '%';
            $stmt = $this->db()->prepare(
                "SELECT id, name AS label, part_code, sku, unit_price, stock_quantity
                   FROM stock_items
                  WHERE is_active = 1
                    AND (name LIKE ? OR part_code LIKE ? OR sku LIKE ?)
               ORDER BY name
                  LIMIT ?"
            );
            $stmt->execute([$like, $like, $like, self::MAX_RESULTS]);
            return $this->success($stmt->fetchAll(\PDO::FETCH_ASSOC));
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError('Autocomplete products error', $e);
        }
    }

    /** GET /api/v1/autocomplete/employees */
    public function employees(): Response
    {
        try {
            $this->requirePermission('employee', 'index');
            $q = $this->getQuery();
            if ($q === '') {
                return $this->success([]);
            }
            $like = '%' . SecurityHelper::escapeSqlLike($q) . '%';
            $stmt = $this->db()->prepare(
                "SELECT id,
                        CONCAT(name, ' (', role, ')') AS label,
                        name, role
                   FROM users
                  WHERE is_active = 1
                    AND (name LIKE ? OR email LIKE ?)
               ORDER BY name
                  LIMIT ?"
            );
            $stmt->execute([$like, $like, self::MAX_RESULTS]);
            return $this->success($stmt->fetchAll(\PDO::FETCH_ASSOC));
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError('Autocomplete employees error', $e);
        }
    }

    /** GET /api/v1/autocomplete/workorders */
    public function workorders(): Response
    {
        try {
            $this->requirePermission('workorder', 'index');
            $q = $this->getQuery();
            if ($q === '') {
                return $this->success([]);
            }
            $like = '%' . SecurityHelper::escapeSqlLike($q) . '%';
            $stmt = $this->db()->prepare(
                "SELECT w.id,
                        CONCAT(w.workorder_number, ' - ', COALESCE(w.description, '(geen omschrijving)')) AS label,
                        w.workorder_number, w.status, w.customer_name, w.vehicle_info AS license_plate
                   FROM workorders w
                  WHERE w.workorder_number LIKE ? OR w.description LIKE ?
                     OR w.customer_name LIKE ? OR w.vehicle_info LIKE ?
               ORDER BY w.created_at DESC
                  LIMIT ?"
            );
            $stmt->execute([$like, $like, $like, $like, self::MAX_RESULTS]);
            return $this->success($stmt->fetchAll(\PDO::FETCH_ASSOC));
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError('Autocomplete workorders error', $e);
        }
    }
}
