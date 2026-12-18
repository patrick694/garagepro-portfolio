<?php

declare(strict_types=1);

namespace GaragePro\Config;

/**
 * RBAC Permission Matrix.
 *
 * Roles: admin, monteur, receptie, boekhouding
 * Admin has implicit access to everything (handled in check()).
 */
class Permissions
{
    /**
     * Permission matrix: 'resource.action' => [allowed_roles]
     * Use 'resource.*' as a wildcard for all actions on a resource.
     * Admin is always allowed — no need to list 'admin' here.
     */
    private const MATRIX = [
        // ── Customers ──────────────────────────────────────
        'customer.*'           => ['receptie'],
        'customer.index'       => ['receptie', 'monteur', 'boekhouding'],
        'customer.show'        => ['receptie', 'monteur', 'boekhouding'],
        'customer.search'      => ['receptie', 'monteur', 'boekhouding'],
        'customer.gdpr_erase'  => [],            // admin only
        'customer.gdpr_export' => [],            // admin only

        // ── Vehicles ───────────────────────────────────────
        'vehicle.*'            => ['receptie', 'monteur'],

        // ── Workorders ─────────────────────────────────────
        'workorder.*'          => ['receptie', 'monteur'],
        'workorder.cost' => ['boekhouding'], // kostprijzen/marges: admin + boekhouding
        'workorder.cost_summary' => ['boekhouding'],
        'workorder.sync_time' => ['receptie', 'boekhouding'],
        'workorder.sync_all_time' => ['boekhouding'],

        // ── Workorder lines ────────────────────────────────
        'workorder_line.*'     => ['receptie', 'monteur'],

        // ── Suppliers ──────────────────────────────────────
        'supplier.*'           => ['receptie'],
        'supplier.index'       => ['receptie', 'monteur'],
        'supplier.show'        => ['receptie', 'monteur'],
        'supplier.search'      => ['receptie', 'monteur'],
        'supplier.categories'  => ['receptie', 'monteur'],
        'supplier.contacts'    => ['receptie', 'monteur'],
        'supplier.credentials' => [],            // admin only

        // ── Orders (purchase orders) ───────────────────────
        'order.*'              => ['receptie'],
        'order.index'          => ['receptie', 'monteur'],
        'order.show'           => ['receptie', 'monteur'],

        // ── Stock / articles ───────────────────────────────
        'stock.*'              => ['receptie'],
        'stock.index'          => ['receptie', 'monteur'],
        'stock.show'           => ['receptie', 'monteur'],
        'stock.search'         => ['receptie', 'monteur'],

        // ── Invoices ───────────────────────────────────────
        'invoice.*'            => ['receptie', 'boekhouding'],
        'invoice.destroy'      => ['boekhouding'],  // only accountant deletes
        'invoice.archive_export' => ['boekhouding'],

        // ── Invoice lines ──────────────────────────────────
        'invoice_line.*'       => ['receptie', 'boekhouding'],

        // ── Planning ───────────────────────────────────────
        'planning.*'           => ['receptie', 'monteur'],

        // ── Online boekingen (staff-beheer) ────────────────
        'booking.*'            => ['receptie'],

        // ── Time entries ───────────────────────────────────
        'time_entry.*'         => ['receptie', 'monteur', 'boekhouding'],

        // ── Employees ──────────────────────────────────────
        'employee.*'           => [],             // admin only
        'employee.index'       => ['receptie', 'monteur', 'boekhouding'],
        'employee.show'        => ['receptie', 'monteur', 'boekhouding'],

        'coda.*'               => ['boekhouding'],
        'div.*'                => ['boekhouding'],

        // ── Cashbook ───────────────────────────────────────
        'cashbook.*'           => ['boekhouding'],
        'cashbook.index'       => ['receptie', 'boekhouding'],

        // ── Contracts ──────────────────────────────────────
        'contract.*'           => ['receptie'],

        // ── Car Hotel ──────────────────────────────────────
        'car_hotel.*'          => ['receptie'],

        // ── Garage Register ────────────────────────────────
        'garage_register.*'    => ['receptie'],
        'garage_register.export' => ['receptie', 'boekhouding'],
        'audit.*'              => [],             // admin only

        // ── Fleet ──────────────────────────────────────────
        'fleet.*'              => ['receptie'],

        // ── Replacement vehicles ───────────────────────────
        'replacement_vehicle.*' => ['receptie', 'monteur'],

        // ── Email ──────────────────────────────────────────
        'email.*'              => ['receptie'],

        // ── Notifications ──────────────────────────────────
        'notification.*'       => ['receptie', 'monteur', 'boekhouding'],
        'notification.werkorder_status' => ['receptie'],
        'notification.history' => ['receptie', 'boekhouding'],
        'notification.log'     => [],            // admin only (ontvanger-e-mails)

        // ── Google Calendar ────────────────────────────────
        'google.*'             => ['receptie'],

        // ── Peppol / e-invoicing ───────────────────────────
        'peppol.*'             => ['boekhouding'],
        'peppol.status'        => ['receptie', 'boekhouding'],
        'peppol.log'           => ['receptie', 'boekhouding'],

        // ── Car-Pass ───────────────────────────────────────
        'carpass.*'            => ['receptie', 'monteur'],
        'carpass.getSettings'  => ['receptie'],
        'carpass.updateSettings' => ['receptie'],
        'carpass.testConnection' => ['receptie'],

        // ── Sepay (payments) ───────────────────────────────
        'sepay.*'              => [],             // admin only
        'sepay.startPayment'   => ['receptie'],
        'sepay.getStatus'      => ['receptie'],
        'sepay.getTransactions' => ['receptie', 'boekhouding'],

        // ── Users ──────────────────────────────────────────
        'user.*'               => [],             // admin only

        // ── Backups ────────────────────────────────────────
        'backup.*'             => [],             // admin only

        // ── Klantenportaal (admin beheer) ───────────────────
        'customer_portal.*'    => ['receptie'],
        'customer_portal.destroy' => [],          // admin only

        // ── Rapportages ────────────────────────────────────
        'report.*'             => ['boekhouding'],
        'settings.index'       => ['receptie', 'boekhouding'],
        'backup.history'       => [],
        'health.index'         => [],
        'search.*'             => ['receptie', 'monteur', 'boekhouding'],
        'status.*'             => ['receptie', 'monteur', 'boekhouding'],
        'report.index'         => ['boekhouding', 'receptie'],
    ];

    /**
     * Check whether the given role may perform resource.action.
     *
     * Lookup order:
     *   1) exact key  "resource.action"
     *   2) wildcard   "resource.*"
     *   3) deny by default
     *
     * Admin always passes.
     */
    public static function check(string $resource, string $action, string $role): bool
    {
        if ($role === 'admin') {
            return true;
        }

        $key = "{$resource}.{$action}";

        // 1) Exact match
        if (isset(self::MATRIX[$key])) {
            return in_array($role, self::MATRIX[$key], true);
        }

        // 2) Wildcard
        $wildcard = "{$resource}.*";
        if (isset(self::MATRIX[$wildcard])) {
            return in_array($role, self::MATRIX[$wildcard], true);
        }

        // 3) Deny by default
        return false;
    }

    /**
     * Return the allowed roles for a given resource.action.
     * Always includes 'admin'.
     *
     * @return string[]
     */
    public static function getAllowedRoles(string $resource, string $action): array
    {
        $key = "{$resource}.{$action}";

        if (isset(self::MATRIX[$key])) {
            $roles = self::MATRIX[$key];
        } elseif (isset(self::MATRIX["{$resource}.*"])) {
            $roles = self::MATRIX["{$resource}.*"];
        } else {
            $roles = [];
        }

        // Admin always allowed (never listed in MATRIX)
        array_unshift($roles, 'admin');

        return $roles;
    }
}
