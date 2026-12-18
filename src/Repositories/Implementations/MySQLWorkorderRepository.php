<?php

declare(strict_types=1);

namespace GaragePro\Repositories\Implementations;

use GaragePro\Core\Repository;
use GaragePro\Core\Database;
use GaragePro\Repositories\Interfaces\WorkorderRepositoryInterface;

/**
 * MySQL Workorder Repository
 */
class MySQLWorkorderRepository extends Repository implements WorkorderRepositoryInterface
{
    protected string $table = 'workorders';

    public function findByStatus(string $status): array
    {
        $sql = "SELECT * FROM {$this->table} WHERE status = ?";
        return Database::fetchAll($sql, [$status]);
    }

    public function findByCustomer(int $customerId): array
    {
        $sql = "SELECT * FROM {$this->table} WHERE customer_id = ?";
        return Database::fetchAll($sql, [$customerId]);
    }

    public function create(array $data): ?int
    {
        $data['created_at'] = date('Y-m-d H:i:s');
        $data['updated_at'] = date('Y-m-d H:i:s');

        $columns = implode(', ', array_keys($data));
        $placeholders = implode(', ', array_fill(0, count($data), '?'));
        $sql = "INSERT INTO {$this->table} ({$columns}) VALUES ({$placeholders})";

        Database::execute($sql, array_values($data));
        return (int)Database::lastInsertId() ?: null;
    }

    public function update(int $id, array $data): bool
    {
        $data['updated_at'] = date('Y-m-d H:i:s');
        return parent::update($id, $data);
    }

    public function updateStatus(int $id, string $status): bool
    {
        return $this->update($id, ['status' => $status]);
    }

    public function getSupplierOrders(int $workorderId): array
    {
        $sql = "SELECT * FROM orders WHERE workorder_id = ?";
        return Database::fetchAll($sql, [$workorderId]);
    }

    public function search(string $query): array
    {
        $like = "%{$query}%";
        $sql = "SELECT * FROM {$this->table} "
            . "WHERE workorder_number LIKE ? OR description LIKE ? "
            . "OR customer_name LIKE ? OR vehicle_info LIKE ? ORDER BY id DESC LIMIT 100";
        return Database::fetchAll($sql, [$like, $like, $like, $like]);
    }

    public function paginate(int $page = 1, int $perPage = 50, array $filters = []): array
    {
        $where = [];
        $params = [];

        foreach ($filters as $col => $val) {
            if ($col === 'search') {
                $searchCols = ['workorder_number', 'description', 'customer_name', 'vehicle_info'];
                $sw = array_map(fn($c) => "{$c} LIKE ?", $searchCols);
                $where[] = '(' . implode(' OR ', $sw) . ')';
                foreach ($searchCols as $_) {
                    $params[] = "%{$val}%";
                }
            } else {
                $where[] = "{$col} = ?";
                $params[] = $val;
            }
        }

        $whereSql = !empty($where) ? ' WHERE ' . implode(' AND ', $where) : '';

        $countSql = "SELECT COUNT(*) as total FROM {$this->table}{$whereSql}";
        $countResult = Database::fetchOne($countSql, $params);
        $total = (int)($countResult['total'] ?? 0);

        $offset = ($page - 1) * $perPage;
        $sql = "SELECT * FROM {$this->table}{$whereSql} ORDER BY id DESC LIMIT {$perPage} OFFSET {$offset}";
        $items = Database::fetchAll($sql, $params);

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'pages' => $total > 0 ? (int)ceil($total / $perPage) : 0,
        ];
    }
}
