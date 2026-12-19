<?php

declare(strict_types=1);

namespace GaragePro\Core;

use GaragePro\Utils\SecurityHelper;

/**
 * Generic Repository — configurable via constructor
 * Used by ResourceController for standard CRUD without custom repo classes.
 */
class GenericRepository extends Repository
{
    protected string $table;
    private array $allowedColumns;
    private array $searchColumns;

    public function __construct(string $table, array $allowedColumns = [], array $searchColumns = [])
    {
        parent::__construct();
        $this->table = $table;
        $this->allowedColumns = $allowedColumns;
        $this->searchColumns = $searchColumns;
    }

    /**
     * Create a new record, filtering to allowed columns only.
     */
    public function create(array $data): ?int
    {
        $filtered = $this->filterAllowed($data);
        $filtered['created_at'] = date('Y-m-d H:i:s');
        if ($this->hasColumn('updated_at')) {
            $filtered['updated_at'] = date('Y-m-d H:i:s');
        }
        return $this->insert($filtered);
    }

    /**
     * Update a record by ID.
     */
    public function updateRecord(int $id, array $data): bool
    {
        unset($data['id'], $data['created_at']);
        $filtered = $this->filterAllowed($data);
        if ($this->hasColumn('updated_at')) {
            $filtered['updated_at'] = date('Y-m-d H:i:s');
        }
        return $this->update($id, $filtered);
    }

    /**
     * Delete a record by ID.
     */
    public function deleteRecord(int $id): bool
    {
        return $this->delete($id);
    }

    /**
     * Search across configured search columns.
     */
    public function search(string $query): array
    {
        if (empty($this->searchColumns)) {
            return $this->findAll();
        }
        $like = "%" . \GaragePro\Utils\SecurityHelper::escapeSqlLike($query) . "%";
        $wheres = array_map(fn($col) => $this->sanitizeColumn($col) . " LIKE ?", $this->searchColumns);
        $sql = "SELECT * FROM {$this->table} WHERE " . implode(' OR ', $wheres) . " ORDER BY id DESC LIMIT 100";
        return Database::fetchAll($sql, array_fill(0, count($this->searchColumns), $like));
    }

    /**
     * Get paginated results with optional filters.
     */
    public function paginateFiltered(int $page, int $perPage, array $filters = []): array
    {
        $where = [];
        $params = [];

        foreach ($filters as $col => $val) {
            if ($col === 'search' && !empty($this->searchColumns)) {
                $searchWheres = array_map(fn($c) => $this->sanitizeColumn($c) . " LIKE ?", $this->searchColumns);
                $where[] = '(' . implode(' OR ', $searchWheres) . ')';
                foreach ($this->searchColumns as $_) {
                    $params[] = '%' . SecurityHelper::escapeSqlLike($val) . '%';
                }
            } elseif ($val === null) {
                $where[] = $this->sanitizeColumn($col) . " IS NULL";
            } else {
                $where[] = $this->sanitizeColumn($col) . " = ?";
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

    /**
     * Filter data to only allowed columns.
     */
    private function filterAllowed(array $data): array
    {
        if (empty($this->allowedColumns)) {
            return $data;
        }
        return array_intersect_key($data, array_flip($this->allowedColumns));
    }

    /**
     * Check if a column exists in the table (cached per table).
     */
    private function hasColumn(string $col): bool
    {
        static $cache = [];
        $key = $this->table;

        if (!isset($cache[$key])) {
            if (Database::getInstance()->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                // Gedragstests draaien op SQLite; INFORMATION_SCHEMA
                // bestaat daar niet.
                $rows = Database::fetchAll("PRAGMA table_info({$this->table})");
                $cache[$key] = array_map(fn($r) => $r['name'], $rows);
            } else {
                $sql = "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?";
                $rows = Database::fetchAll($sql, [$this->table]);
                $cache[$key] = array_map(fn($r) => $r['COLUMN_NAME'], $rows);
            }
        }

        return in_array($col, $cache[$key]);
    }
}
