<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\Response;
use GaragePro\Core\Database;
use GaragePro\Utils\SecurityHelper;

class SearchController extends Controller
{
    public function search(): Response
    {
        try {
            $this->requireAuth();
            
            $query = $this->getRequest()->getQuery('query') ?? $this->getRequest()->getQuery('q');
            $limit = (int)($this->getRequest()->getQuery('limit') ?? 10);
            
            if (empty($query) || strlen($query) < 2) {
                return $this->error('Query moet minimaal 2 tekens bevatten', 'INVALID_QUERY', [], 400);
            }
            
            $query = trim($query);
            if (strlen($query) > 100) {
                $query = substr($query, 0, 100);
            }
            
            $results = [
                'query' => $query,
                'results' => [
                    'customers' => $this->searchCustomers($query, $limit),
                    'workorders' => $this->searchWorkorders($query, $limit),
                    'orders' => $this->searchOrders($query, $limit),
                    'invoices' => $this->searchInvoices($query, $limit),
                    'vehicles' => $this->searchVehicles($query, $limit),
                ],
                'total_results' => 0,
            ];
            
            foreach ($results['results'] as $category => $items) {
                $results['total_results'] += count($items);
            }
            
            return $this->success($results);
            
        } catch (\Exception $e) {
            return $this->error('Zoekfout', 'SEARCH_ERROR', [], 500);
        }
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
        
        $sql = "SELECT id, workorder_number, customer_name, vehicle_info, status, 'werkorder' as result_type
                FROM workorders
                WHERE id = ? OR workorder_number LIKE ? OR customer_name LIKE ?
                ORDER BY created_at DESC LIMIT ?";
        
        return Database::fetchAll($sql, [$queryInt, $like, $like, $limit]);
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
        
        $sql = "SELECT i.id, i.invoice_number, c.name AS customer_name, i.total AS total_amount, i.payment_status, 'factuur' as result_type
                FROM invoices i
                LEFT JOIN customers c ON c.id = i.customer_id
                WHERE i.id = ? OR i.invoice_number LIKE ? OR c.name LIKE ?
                ORDER BY i.issue_date DESC LIMIT ?";
        
        return Database::fetchAll($sql, [$queryInt, $like, $like, $limit]);
    }
    
    private function searchVehicles(string $query, int $limit): array
    {
        $like = '%' . SecurityHelper::escapeSqlLike($query) . '%';
        $queryInt = is_numeric($query) ? (int)$query : 0;
        
        $sql = "SELECT v.id, v.license_plate, CONCAT(v.make, ' ', v.model) as vehicle_info, c.name as customer_name, 'voertuig' as result_type
                FROM vehicles v LEFT JOIN customers c ON v.customer_id = c.id
                WHERE v.id = ? OR v.license_plate LIKE ? OR v.vin LIKE ?
                ORDER BY v.id DESC LIMIT ?";
        
        return Database::fetchAll($sql, [$queryInt, $like, $like, $limit]);
    }
    
    public function quickSearch(): Response
    {
        try {
            $this->requireAuth();
            $query = $this->getRequest()->getQuery('query') ?? $this->getRequest()->getQuery('q');
            
            if (empty($query) || strlen($query) < 2) {
                return $this->success(['results' => []]);
            }
            
            $query = trim($query);
            $like = '%' . SecurityHelper::escapeSqlLike($query) . '%';
            $queryInt = is_numeric($query) ? (int)$query : 0;
            $limit = 5;
            
            $results = [];
            
            $sql = "SELECT id, COALESCE(company_name, name) as label, 'customer' as type FROM customers WHERE is_active = 1 AND (id = ? OR name LIKE ? OR first_name LIKE ? OR company_name LIKE ? OR email LIKE ?) LIMIT ?";
            $results = array_merge($results, Database::fetchAll($sql, [$queryInt, $like, $like, $like, $like, $limit]));
            
            $sql = "SELECT id, workorder_number as label, 'workorder' as type FROM workorders WHERE id = ? OR workorder_number LIKE ? LIMIT ?";
            $results = array_merge($results, Database::fetchAll($sql, [$queryInt, $like, $limit]));
            
            $sql = "SELECT id, invoice_number as label, 'invoice' as type FROM invoices WHERE id = ? OR invoice_number LIKE ? LIMIT ?";
            $results = array_merge($results, Database::fetchAll($sql, [$queryInt, $like, $limit]));
            
            $sql = "SELECT id, CONCAT(license_plate, ' — ', make, ' ', model) as label, 'vehicle' as type FROM vehicles WHERE id = ? OR license_plate LIKE ? OR make LIKE ? OR model LIKE ? OR vin LIKE ? LIMIT ?";
            $results = array_merge($results, Database::fetchAll($sql, [$queryInt, $like, $like, $like, $like, $limit]));
            return $this->success(['query' => $query, 'results' => array_slice($results, 0, 20)]);
        } catch (\Exception $e) {
            return $this->error('Zoekfout', 'SEARCH_ERROR', [], 500);
        }
    }
}
