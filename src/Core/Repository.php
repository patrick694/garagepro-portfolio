<?php

declare(strict_types=1);

namespace GaragePro\Core;

use PDO;

/**
 * Base Repository - Abstract class for all repositories
 */
abstract class Repository
{
    protected PDO $db;
    protected Logger $logger;
    protected string $table;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->logger = new Logger();
    }

    /**
     * Find by ID
     */
    public function findById(int $id): ?array
    {
        $sql = "SELECT * FROM {$this->table} WHERE id = ?";
        return Database::fetchOne($sql, [$id]);
    }

    /**
     * Find all
     */
    /** Harde cap voor ?all=1-dumps: nooit ongelimiteerd. */
    public const ALL_CAP = 1000;

    public function findAll(): array
    {
        $cap = self::ALL_CAP;
        $sql = "SELECT * FROM {$this->table} LIMIT {$cap}";
        return Database::fetchAll($sql);
    }

    /**
     * Whitelist column name to prevent SQL injection.
     */
    protected function sanitizeColumn(string $column): string
    {
        if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $column)) {
            throw new \InvalidArgumentException("Invalid column name: {$column}");
        }
        return "`{$column}`";
    }

    /**
     * Find by criteria
     */
    public function findBy(array $criteria): array
    {
        $where = [];
        $params = [];

        foreach ($criteria as $key => $value) {
            $where[] = $this->sanitizeColumn($key) . " = ?";
            $params[] = $value;
        }

        $whereSql = implode(' AND ', $where);
        $sql = "SELECT * FROM {$this->table} WHERE {$whereSql}";

        return Database::fetchAll($sql, $params);
    }

    /**
     * Find one by criteria
     */
    public function findOneBy(array $criteria): ?array
    {
        $where = [];
        $params = [];

        foreach ($criteria as $key => $value) {
            $where[] = $this->sanitizeColumn($key) . " = ?";
            $params[] = $value;
        }

        $whereSql = implode(' AND ', $where);
        $sql = "SELECT * FROM {$this->table} WHERE {$whereSql} LIMIT 1";

        return Database::fetchOne($sql, $params);
    }

    /**
     * Count all
     */
    public function count(): int
    {
        $sql = "SELECT COUNT(*) as count FROM {$this->table}";
        $result = Database::fetchOne($sql);
        return $result['count'] ?? 0;
    }

    /**
     * Count by criteria
     */
    public function countBy(array $criteria): int
    {
        $where = [];
        $params = [];

        foreach ($criteria as $key => $value) {
            $where[] = $this->sanitizeColumn($key) . " = ?";
            $params[] = $value;
        }

        $whereSql = implode(' AND ', $where);
        $sql = "SELECT COUNT(*) as count FROM {$this->table} WHERE {$whereSql}";
        $result = Database::fetchOne($sql, $params);

        return $result['count'] ?? 0;
    }

    /**
     * Get paginated results
     */
    public function paginate(int $page = 1, int $perPage = 50): array
    {
        $offset = ($page - 1) * $perPage;
        $total = $this->count();

        $sql = "SELECT * FROM {$this->table} LIMIT " . (int)$perPage . " OFFSET " . (int)$offset;
        $items = Database::fetchAll($sql);

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'pages' => ceil($total / $perPage),
        ];
    }

    /**
     * Scope: filter by status column.
     */
    public function scopeStatus(string $status, string $column = 'status'): array
    {
        return $this->findBy([$column => $status]);
    }

    /**
     * Scope: filter active records.
     */
    public function scopeActive(string $column = 'is_active'): array
    {
        return $this->findBy([$column => 1]);
    }

    /**
     * Scope: filter by customer relation.
     */
    public function scopeCustomer(int $customerId, string $column = 'customer_id'): array
    {
        return $this->findBy([$column => $customerId]);
    }

    /**
     * Scope: filter by date range on a single column.
     */
    public function scopeDateRange(
        string $column,
        ?string $from,
        ?string $to,
        int $limit = 200,
        string $orderBy = 'id',
        string $direction = 'DESC'
    ): array {
        $safeColumn = $this->sanitizeColumn($column);
        $safeOrderBy = $this->sanitizeColumn($orderBy);
        $dir = strtoupper($direction) === 'ASC' ? 'ASC' : 'DESC';

        $where = [];
        $params = [];

        if (!empty($from)) {
            $where[] = "{$safeColumn} >= ?";
            $params[] = $from;
        }

        if (!empty($to)) {
            $where[] = "{$safeColumn} <= ?";
            $params[] = $to;
        }

        $whereSql = !empty($where) ? (' WHERE ' . implode(' AND ', $where)) : '';
        $limit = max(1, min($limit, 1000));

        $sql = "SELECT * FROM {$this->table}{$whereSql} ORDER BY {$safeOrderBy} {$dir} LIMIT {$limit}";

        return Database::fetchAll($sql, $params);
    }

    /**
     * Insert record
     */
    protected function insert(array $data): ?int
    {
        $columns = implode(', ', array_map(fn($c) => $this->sanitizeColumn($c), array_keys($data)));
        $placeholders = implode(', ', array_fill(0, count($data), '?'));
        $sql = "INSERT INTO {$this->table} ({$columns}) VALUES ({$placeholders})";

        Database::execute($sql, array_values($data));
        $lastId = Database::lastInsertId();

        return $lastId ? (int)$lastId : null;
    }

    /**
     * Update record
     */
    protected function update(int $id, array $data): bool
    {
        $set = [];
        $params = [];

        foreach ($data as $key => $value) {
            $set[] = $this->sanitizeColumn($key) . " = ?";
            $params[] = $value;
        }

        $params[] = $id;
        $setSql = implode(', ', $set);
        $sql = "UPDATE {$this->table} SET {$setSql} WHERE id = ?";

        Database::execute($sql, $params);
        return true;
    }

    /**
     * Delete record
     */
    protected function delete(int $id): bool
    {
        $sql = "DELETE FROM {$this->table} WHERE id = ?";
        Database::execute($sql, [$id]);
        return true;
    }

    /**
     * Get database instance
     */
    protected function getDb(): PDO
    {
        return $this->db;
    }

    /**
     * Get logger instance
     */
    protected function getLogger(): Logger
    {
        return $this->logger;
    }
}
