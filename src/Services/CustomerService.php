<?php

declare(strict_types=1);

namespace GaragePro\Services;

use GaragePro\Core\Database;
use GaragePro\Core\Service;

class CustomerService extends Service
{
    public function generateCustomerNumber(): string
    {
        $result = Database::fetchOne(
            "SELECT customer_number FROM customers
             WHERE customer_number LIKE 'KL-%'
             ORDER BY CAST(SUBSTRING(customer_number, 4) AS UNSIGNED) DESC
             LIMIT 1"
        );

        if ($result && !empty($result['customer_number'])) {
            $lastNumber = (int) substr($result['customer_number'], 3);
            $nextNumber = $lastNumber + 1;
        } else {
            $nextNumber = 1;
        }

        return 'KL-' . str_pad((string) $nextNumber, 5, '0', STR_PAD_LEFT);
    }

    public function eraseForGdpr(int $customerId, int $userId, ?string $originalName = null): void
    {
        Database::beginTransaction();

        try {
            Database::execute(
                "UPDATE customers SET
                    name = 'GDPR Verwijderd',
                    first_name = '',
                    company_name = '',
                    email = NULL,
                    phone = '',
                    address = '',
                    city = '',
                    postal_code = '',
                    country = '',
                    notes = '',
                    gdpr_consent = 0,
                    gdpr_consent_date = NULL,
                    is_active = 0,
                    gdpr_erased_at = NOW(),
                    gdpr_erased_by = ?
                 WHERE id = ?",
                [$userId, $customerId]
            );

            Database::execute(
                "UPDATE workorders SET customer_name = 'GDPR Verwijderd' WHERE customer_id = ?",
                [$customerId]
            );

            Database::execute(
                "UPDATE invoices SET customer_name = 'GDPR Verwijderd' WHERE customer_id = ?",
                [$customerId]
            );

            Database::execute(
                "UPDATE vehicles SET notes = '', is_active = 0 WHERE customer_id = ?",
                [$customerId]
            );

            $this->logInfo('GDPR erasure completed', [
                'customer_id' => $customerId,
                'erased_by' => $userId,
                'original_name' => $originalName ?? 'unknown',
            ]);

            Database::commit();
        } catch (\Throwable $e) {
            Database::rollback();
            throw $e;
        }
    }

    public function buildGdprExport(int $customerId, array $customer): array
    {
        $vehicles = Database::fetchAll(
            "SELECT id, license_plate, vin, make, model, year, fuel_type, mileage, color, notes, keurings_datum
             FROM vehicles WHERE customer_id = ?",
            [$customerId]
        );

        $workorders = Database::fetchAll(
            "SELECT id, workorder_number, description, status, start_date, completed_date, notes
             FROM workorders WHERE customer_id = ?",
            [$customerId]
        );

        $invoices = Database::fetchAll(
            "SELECT id, invoice_number, type, subtotal, vat_amount, total_amount, payment_status, issue_date, due_date
             FROM invoices WHERE customer_id = ?",
            [$customerId]
        );

        $contracts = Database::fetchAll(
            "SELECT id, contract_number, type, start_date, end_date, amount, status
             FROM contracts WHERE customer_id = ?",
            [$customerId]
        );

        return [
            'gdpr_export' => [
                'version' => '1.0',
                'exported_at' => date('c'),
                'data_controller' => 'GaragePro Demo',
                'legal_basis' => 'GDPR Art. 20 — Right to data portability',
            ],
            'personal_data' => [
                'type' => $customer['type'] ?? null,
                'name' => $customer['name'] ?? null,
                'first_name' => $customer['first_name'] ?? null,
                'company_name' => $customer['company_name'] ?? null,
                'email' => $customer['email'] ?? null,
                'phone' => $customer['phone'] ?? null,
                'address' => $customer['address'] ?? null,
                'city' => $customer['city'] ?? null,
                'postal_code' => $customer['postal_code'] ?? null,
                'country' => $customer['country'] ?? null,
                'vat_number' => $customer['vat_number'] ?? null,
                'gdpr_consent' => $customer['gdpr_consent'] ?? null,
                'gdpr_consent_date' => $customer['gdpr_consent_date'] ?? null,
                'last_visit' => $customer['last_visit'] ?? null,
                'created_at' => $customer['created_at'] ?? null,
            ],
            'vehicles' => $vehicles,
            'workorders' => $workorders,
            'invoices' => $invoices,
            'contracts' => $contracts,
        ];
    }
}
