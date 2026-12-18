<?php

declare(strict_types=1);

namespace GaragePro\Repositories\Implementations;

use GaragePro\Core\Repository;
use GaragePro\Core\Database;
use GaragePro\Repositories\Interfaces\SupplierRepositoryInterface;
use GaragePro\Utils\Crypto;

/**
 * MySQL Supplier Repository — V2
 *
 * Ondersteuning voor alle uitgebreide leveranciersvelden,
 * contactpersonen, zoekfunctie en gepagineerde filtering.
 */
class MySQLSupplierRepository extends Repository implements SupplierRepositoryInterface
{
    protected string $table = 'suppliers';

    public function findByCategory(string $category): array
    {
        $sql = "SELECT * FROM {$this->table} WHERE category = ? ORDER BY name";
        return Database::fetchAll($sql, [$category]);
    }

    public function findByStatus(string $status): array
    {
        $sql = "SELECT * FROM {$this->table} WHERE status = ? ORDER BY name";
        return Database::fetchAll($sql, [$status]);
    }

    public function findActive(): array
    {
        $sql = "SELECT * FROM {$this->table} WHERE status = 'actief' AND is_active = 1 ORDER BY name LIMIT 1000";
        return Database::fetchAll($sql);
    }

    /**
     * Zoek leveranciers op naam, contactpersoon, email of leveranciersnummer.
     */
    public function search(string $query): array
    {
        $like = "%{$query}%";
        $sql = "SELECT * FROM {$this->table}
                WHERE name LIKE ? OR contact_person LIKE ? OR email LIKE ?
                   OR supplier_number LIKE ? OR vat_number LIKE ? OR city LIKE ?
                ORDER BY name LIMIT 50";
        return Database::fetchAll($sql, [$like, $like, $like, $like, $like, $like]);
    }

    public function create(array $data): ?int
    {
        // Filter alleen bestaande kolommen
        $allowed = [
            'supplier_number', 'name', 'contact_person', 'email', 'email_invoicing',
            'email_orders', 'phone', 'phone2', 'mobile', 'website', 'address',
            'postal_code', 'city', 'country', 'language', 'vat_number',
            'vat_percentage', 'customer_number', 'iban', 'category',
            'result_account', 'hide_prices_on_order', 'avg_delivery_days', 'type',
            'payment_terms', 'minimum_order_amount', 'status', 'is_active',
            'notes', 'created_at', 'updated_at',
        ];
        $filtered = array_intersect_key($data, array_flip($allowed));

        $columns = implode(', ', array_keys($filtered));
        $placeholders = implode(', ', array_fill(0, count($filtered), '?'));
        $sql = "INSERT INTO {$this->table} ({$columns}) VALUES ({$placeholders})";

        Database::execute($sql, array_values($filtered));
        return (int)Database::lastInsertId() ?: null;
    }

    public function update(int $id, array $data): bool
    {
        // Alleen bekende kolommen interpoleren: client-keys mogen nooit
        // als kolomnaam in de SQL terechtkomen.
        $allowed = [
            'supplier_number', 'name', 'contact_person', 'email', 'email_invoicing',
            'email_orders', 'phone', 'phone2', 'mobile', 'website', 'address',
            'postal_code', 'city', 'country', 'language', 'vat_number',
            'vat_percentage', 'customer_number', 'iban', 'category',
            'result_account', 'hide_prices_on_order', 'avg_delivery_days', 'type',
            'payment_terms', 'minimum_order_amount', 'status', 'is_active', 'notes',
        ];
        $data = array_intersect_key($data, array_flip($allowed));
        $data['updated_at'] = date('Y-m-d H:i:s');
        return parent::update($id, $data);
    }

    public function delete(int $id): bool
    {
        return parent::delete($id);
    }

    // ── Credentials ────────────────────────────────────────────────────

    public function getCredentials(int $id): ?array
    {
        $sql = "SELECT * FROM supplier_credentials WHERE supplier_id = ?";
        $row = Database::fetchOne($sql, [$id]);
        if ($row) {
            foreach (['api_key', 'password', 'auth_token'] as $field) {
                if (isset($row[$field])) {
                    $row[$field] = Crypto::decrypt((string) $row[$field]);
                }
            }
        }
        return $row;
    }

    public function saveCredentials(int $supplierId, array $credentials): bool
    {
        $allowed = ['api_key', 'api_endpoint', 'portal_url', 'username', 'password', 'auth_token', 'token_expires_at', 'is_active'];
        $credentials = array_intersect_key($credentials, array_flip($allowed));
        foreach (['api_key', 'password', 'auth_token'] as $field) {
            if (isset($credentials[$field])) {
                $credentials[$field] = Crypto::encrypt((string) $credentials[$field]);
            }
        }
        $existing = $this->getCredentials($supplierId);

        if ($existing) {
            $setClause = implode(', ', array_map(fn($key) => "{$key} = ?", array_keys($credentials)));
            $params = array_values($credentials);
            $params[] = $supplierId;
            $sql = "UPDATE supplier_credentials SET {$setClause}, updated_at = NOW() WHERE supplier_id = ?";
        } else {
            $credentials['supplier_id'] = $supplierId;
            $columns = implode(', ', array_keys($credentials));
            $placeholders = implode(', ', array_fill(0, count($credentials), '?'));
            $sql = "INSERT INTO supplier_credentials ({$columns}) VALUES ({$placeholders})";
            $params = array_values($credentials);
        }

        Database::execute($sql, $params);
        return true;
    }

    // ── Contactpersonen ────────────────────────────────────────────────

    public function getContacts(int $supplierId): array
    {
        $sql = "SELECT * FROM supplier_contacts WHERE supplier_id = ? ORDER BY is_primary DESC, name";
        return Database::fetchAll($sql, [$supplierId]);
    }

    public function addContact(int $supplierId, array $contact): ?int
    {
        $allowed = ['name', 'function_title', 'email', 'phone', 'mobile', 'is_primary', 'notes'];
        $contact = array_intersect_key($contact, array_flip($allowed));
        $contact['supplier_id'] = $supplierId;
        $columns = implode(', ', array_keys($contact));
        $placeholders = implode(', ', array_fill(0, count($contact), '?'));
        $sql = "INSERT INTO supplier_contacts ({$columns}) VALUES ({$placeholders})";

        Database::execute($sql, array_values($contact));
        return (int)Database::lastInsertId() ?: null;
    }

    public function deleteContact(int $contactId): bool
    {
        $sql = "DELETE FROM supplier_contacts WHERE id = ?";
        Database::execute($sql, [$contactId]);
        return true;
    }

    // ── Nummergeneratie ────────────────────────────────────────────────

    /**
     * Genereer volgend leveranciersnummer (L-0001, L-0002, ...)
     */
    public function generateSupplierNumber(): string
    {
        $sql = "SELECT supplier_number FROM {$this->table} ORDER BY id DESC LIMIT 1";
        $last = Database::fetchOne($sql);

        if ($last && preg_match('/L-(\d+)/', $last['supplier_number'], $m)) {
            $next = (int)$m[1] + 1;
        } else {
            $next = 1;
        }

        return 'L-' . str_pad((string)$next, 4, '0', STR_PAD_LEFT);
    }

    // ── Gepagineerde filtering ─────────────────────────────────────────

    /**
     * Paginate met optionele filters: status, category, search
     */
    public function paginate(int $page = 1, int $perPage = 50, array $filters = []): array
    {
        $where = [];
        $params = [];

        if (!empty($filters['status'])) {
            $where[] = 'status = ?';
            $params[] = $filters['status'];
        }
        if (!empty($filters['category'])) {
            $where[] = 'category = ?';
            $params[] = $filters['category'];
        }
        if (!empty($filters['search'])) {
            $like = "%{$filters['search']}%";
            $where[] = '(name LIKE ? OR contact_person LIKE ? OR email LIKE ? OR supplier_number LIKE ?)';
            array_push($params, $like, $like, $like, $like);
        }

        $whereClause = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        // Totaal
        $countSql = "SELECT COUNT(*) as total FROM {$this->table} {$whereClause}";
        $countResult = Database::fetchOne($countSql, $params);
        $total = (int)($countResult['total'] ?? 0);

        // Data
        $offset = ($page - 1) * $perPage;
        $dataSql = "SELECT * FROM {$this->table} {$whereClause} ORDER BY name LIMIT ? OFFSET ?";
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
