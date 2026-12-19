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
        // Origineel e-mailadres alleen intern nodig om log-PII te
        // vinden; het wordt nergens gelogd.
        $before = Database::fetchOne(
            'SELECT email FROM customers WHERE id = ?',
            [$customerId]
        );
        $originalEmail = is_string($before['email'] ?? null) ? $before['email'] : null;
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
                    vat_number = NULL,
                    last_visit = NULL,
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
                "UPDATE vehicles SET notes = '', is_active = 0 WHERE customer_id = ?",
                [$customerId]
            );

            // Portaal: deactiveer, wis tokens en anonimiseer e-mail
            // (uniek per klant zodat de unique index niet botst).
            Database::execute(
                "UPDATE customer_portal_accounts SET
                    is_active = 0,
                    email = ?,
                    password_hash = ?,
                    invite_token = NULL,
                    invite_expires = NULL,
                    reset_token = NULL,
                    reset_expires = NULL
                 WHERE customer_id = ?",
                [
                    'gdpr-erased-' . $customerId . '@removed',
                    password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT),
                    $customerId,
                ]
            );
            Database::execute(
                "UPDATE customer_portal_log SET
                    ip_address = '0.0.0.0', user_agent = 'GDPR erasure', metadata = NULL
                 WHERE customer_id = ?",
                [$customerId]
            );
            // Online boekingen op dit e-mailadres anonimiseren.
            if ($originalEmail !== null && $originalEmail !== '') {
                Database::execute(
                    "UPDATE online_bookings SET
                        name = 'GDPR Verwijderd', email = 'gdpr-erased@removed',
                        phone = '', notes = NULL, ip_address = NULL
                     WHERE email = ?",
                    [$originalEmail]
                );
                Database::execute(
                    "UPDATE notifications_log SET
                        recipient_email = 'gdpr-erased@removed',
                        body = '[GDPR erasure — geanonimiseerd]'
                     WHERE recipient_email = ?",
                    [$originalEmail]
                );
                // Factuurmail-audit: ontvanger anonimiseren, maar de
                // factuur zelf blijft 10 jaar bewaard (boekhoudplicht).
                Database::execute(
                    "UPDATE invoice_emails SET
                        sent_to = 'gdpr-erased@removed', body_preview = NULL
                     WHERE sent_to = ?",
                    [$originalEmail]
                );
            }

            // Contracten/signaturen/betaallinks/car-hotel/fleet:
            // naam-velden anonimiseren, betaallinks intrekken.
            Database::execute(
                "UPDATE contracts SET customer_name = 'GDPR Verwijderd' WHERE customer_id = ?",
                [$customerId]
            );
            Database::execute(
                "UPDATE quote_signatures SET signer_name = 'GDPR Verwijderd', signer_ip = '0.0.0.0',"
                . " user_agent = NULL, signature_data = ''"
                . ' WHERE customer_id = ?',
                [$customerId]
            );
            Database::execute(
                "UPDATE quote_portal_emails SET email_to = 'gdpr-erased@removed' WHERE customer_id = ?",
                [$customerId]
            );
            Database::execute(
                'UPDATE invoice_payment_links SET revoked_at = NOW()'
                . ' WHERE revoked_at IS NULL AND invoice_id IN'
                . ' (SELECT id FROM invoices WHERE customer_id = ?)',
                [$customerId]
            );
            if ($originalName !== null && trim($originalName) !== '') {
                Database::execute(
                    "UPDATE car_hotel_spots SET customer_name = 'GDPR Verwijderd' WHERE customer_name = ?",
                    [$originalName]
                );
                Database::execute(
                    "UPDATE fleet_vehicles SET customer_name = 'GDPR Verwijderd' WHERE customer_name = ?",
                    [$originalName]
                );
            }

            // Geen PII (naam/e-mail) in het log.
            $this->logInfo('GDPR erasure completed', [
                'customer_id' => $customerId,
                'erased_by' => $userId,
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
            "SELECT id, invoice_number, type, subtotal, vat_amount, total AS total_amount, payment_status, issue_date, due_date
             FROM invoices WHERE customer_id = ?",
            [$customerId]
        );

        $portalAccounts = Database::fetchAll(
            "SELECT email, is_active, last_login, login_count, created_at
             FROM customer_portal_accounts WHERE customer_id = ?",
            [$customerId]
        );
        $bookings = [];
        if (!empty($customer['email'])) {
            $bookings = Database::fetchAll(
                "SELECT booking_date, start_time, license_plate, service, status, created_at
                 FROM online_bookings WHERE email = ?",
                [(string) $customer['email']]
            );
        }
        $signatures = Database::fetchAll(
            "SELECT signer_name, signed_at, signer_ip FROM quote_signatures WHERE customer_id = ?",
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
                'legal_retention' => 'Factuurgegevens worden 10 jaar bewaard '
                    . '(boekhoud-/btw-plicht) en vallen buiten anonimisering',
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
            'quote_signatures' => $signatures,
            'portal_accounts' => $portalAccounts,
            'online_bookings' => $bookings,
        ];
    }
}
