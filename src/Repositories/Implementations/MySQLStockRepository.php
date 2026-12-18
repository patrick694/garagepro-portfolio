<?php

declare(strict_types=1);

namespace GaragePro\Repositories\Implementations;

use GaragePro\Core\Repository;
use GaragePro\Core\Database;
use GaragePro\Repositories\Interfaces\StockRepositoryInterface;

/**
 * MySQL Stock Repository
 */
class MySQLStockRepository extends Repository implements StockRepositoryInterface
{
    protected string $table = 'stock_items';

    /**
     * Voorraadmutatie voor beide hoeveelheidkolommen. Let op: MySQL
     * evalueert SET-toewijzingen van links naar rechts; daarom moet
     * quantity_in_stock vanaf zichzelf ophogen en niet vanaf quantity
     * (dat telde de delta dubbel in quantity_in_stock).
     */
    public const UPDATE_QUANTITY_SQL = 'UPDATE stock_items'
        . ' SET quantity = quantity + ?, quantity_in_stock = quantity_in_stock + ?,'
        . ' last_updated = NOW() WHERE id = ? AND quantity + ? >= 0';

    public function findByPartCode(string $partCode): ?array
    {
        $sql = "SELECT * FROM {$this->table} WHERE part_code = ?";
        return Database::fetchOne($sql, [$partCode]);
    }

    public function getLowStock(int $threshold): array
    {
        $sql = "SELECT * FROM {$this->table} WHERE quantity <= GREATEST(COALESCE(minimum_stock, 0), ?)";
        return Database::fetchAll($sql, [$threshold]);
    }

    public function create(array $data): ?int
    {
        $columns = implode(', ', array_keys($data));
        $placeholders = implode(', ', array_fill(0, count($data), '?'));
        $sql = "INSERT INTO {$this->table} ({$columns}) VALUES ({$placeholders})";

        Database::execute($sql, array_values($data));
        return (int)Database::lastInsertId() ?: null;
    }

    public function update(int $id, array $data): bool
    {
        return parent::update($id, $data);
    }

    public function updateQuantity(int $id, int $quantity): bool
    {
        $stmt = Database::execute(
            self::UPDATE_QUANTITY_SQL,
            [$quantity, $quantity, $id, $quantity]
        );
        return $stmt->rowCount() > 0;
    }

    public function recordMovement(int $stockId, int $quantity, string $type): ?int
    {
        $data = [
            'stock_id' => $stockId,
            'quantity' => $quantity,
            'type' => strtoupper($type), // 'IN', 'OUT', 'ADJUSTMENT' — must match ENUM
            'created_at' => date('Y-m-d H:i:s'),
        ];

        $columns = implode(', ', array_keys($data));
        $placeholders = implode(', ', array_fill(0, count($data), '?'));
        $sql = "INSERT INTO stock_movements ({$columns}) VALUES ({$placeholders})";

        Database::execute($sql, array_values($data));
        return (int)Database::lastInsertId() ?: null;
    }

    public function search(string $query): array
    {
        $like = "%{$query}%";
        $sql = "SELECT * FROM {$this->table} "
            . "WHERE part_code LIKE ? OR part_number LIKE ? OR part_name LIKE ? "
            . "OR ean LIKE ? OR category LIKE ? ORDER BY id DESC LIMIT 100";
        return Database::fetchAll($sql, [$like, $like, $like, $like, $like]);
    }

    public function paginate(int $page = 1, int $perPage = 50, array $filters = []): array
    {
        $where = [];
        $params = [];

        foreach ($filters as $col => $val) {
            if ($col === 'search') {
                $searchCols = ['part_code', 'part_number', 'part_name', 'ean', 'category'];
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
