<?php

declare(strict_types=1);

namespace GaragePro\Services\Invoice;

use GaragePro\Core\Database;

/**
 * InvoiceDataProvider — DB laag voor factuur-gerelateerde operaties.
 */
class InvoiceDataProvider
{
    private ?array $bedrijf = null;

    public function loadInvoiceData(int $invoiceId): ?array
    {
        $invoice = Database::fetchOne(
            "SELECT * FROM invoices WHERE id = ? AND deleted_at IS NULL",
            [$invoiceId]
        );
        if (!$invoice) {
            return null;
        }

        if (!empty($invoice['customer_id'])) {
            $invoice['customer'] = Database::fetchOne(
                "SELECT id, name, first_name, company_name, email, phone,
                        address, city, postal_code, country, vat_number, type
                 FROM customers WHERE id = ?",
                [(int)$invoice['customer_id']]
            );
        }
        $invoice['customer'] = $invoice['customer'] ?? [];
        // Datum dienst: expliciet veld, anders afrondingsdatum werkorder.
        if (empty($invoice['service_date']) && !empty($invoice['workorder_id'])) {
            $wo = Database::fetchOne(
                'SELECT completed_date, actual_completion_date FROM workorders WHERE id = ?',
                [(int) $invoice['workorder_id']]
            );
            $invoice['service_date'] = $wo['completed_date']
                ?? $wo['actual_completion_date'] ?? null;
        }

        // Voertuig via werkorder (plaat/merk/model/VIN) voor de
        // factuurvermelding in legal/PDF; eigen vin-kolom wint.
        $invoice['vehicle'] = null;
        if (!empty($invoice['workorder_id'])) {
            $invoice['vehicle'] = Database::fetchOne(
                'SELECT v.id, v.license_plate, v.vin, v.make, v.model
                 FROM workorders w JOIN vehicles v ON v.id = w.vehicle_id
                 WHERE w.id = ?',
                [(int) $invoice['workorder_id']]
            );
        }
        if (empty($invoice['vin']) && !empty($invoice['vehicle']['vin'])) {
            $invoice['vin'] = $invoice['vehicle']['vin'];
        }

        $invoice['lines'] = Database::fetchAll(
            "SELECT description, quantity, unit_price, vat_percentage, vat_amount, total
             FROM invoice_lines WHERE invoice_id = ? ORDER BY id ASC",
            [$invoiceId]
        );

        return $invoice;
    }

    public function getBedrijf(): array
    {
        if ($this->bedrijf === null) {
            $row = Database::fetchOne("SELECT * FROM company_settings WHERE id = 1");
            if ($row) {
                $this->bedrijf = [
                    'naam'       => $row['company_name'] ?? '',
                    'rechtsvorm' => $row['legal_form']   ?? '',
                    'adres'      => $row['address']      ?? '',
                    'postcode'   => $row['postal_code']  ?? '',
                    'stad'       => $row['city']         ?? '',
                    'tel'        => $row['phone']        ?? '',
                    'email'      => $row['email']        ?? '',
                    'btw'        => $row['vat_number']   ?? '',
                    'kbo'        => $row['kbo_number']   ?? '',
                    'iban'       => $row['iban']         ?? '',
                    'bic'        => $row['bic']          ?? '',
                    'website'    => $row['website']      ?? '',
                    'logo_url'   => $row['logo_url']     ?? '',
                ];
            } else {
                $this->bedrijf = [
                    'naam' => '', 'rechtsvorm' => '', 'adres' => '',
                    'postcode' => '', 'stad' => '', 'tel' => '',
                    'email' => '', 'btw' => '', 'kbo' => '', 'iban' => '', 'bic' => '',
                    'website' => '', 'logo_url' => '',
                ];
            }
        }
        return $this->bedrijf;
    }

    public function markAsSent(int $invoiceId): void
    {
        $now = date('Y-m-d');
        Database::execute(
            "UPDATE invoices
             SET sent_date = COALESCE(sent_date, ?),
                 payment_status = CASE
                     WHEN payment_status = 'concept' THEN 'verstuurd'
                     ELSE payment_status
                 END,
                 updated_at = NOW()
             WHERE id = ?",
            [$now, $invoiceId]
        );
    }

    /**
     * Haal alle facturen op met status 'verstuurd' waarvan de vervaldatum is verstreken.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getOverdueInvoices(): array
    {
        return Database::fetchAll("
            SELECT
                i.id,
                i.invoice_number,
                i.due_date,
                i.total AS total_amount,
                i.customer_id,
                c.name          AS customer_name,
                c.first_name    AS customer_first_name,
                c.email         AS customer_email
            FROM invoices i
            LEFT JOIN customers c ON c.id = i.customer_id
            WHERE i.payment_status IN ('open', 'verstuurd', 'deels_betaald')
              AND i.due_date < CURDATE()
              AND i.deleted_at IS NULL
            ORDER BY i.due_date ASC
        ");
    }

    /**
     * Zet de status van een factuur op 'vervallen'.
     */
    public function markAsOverdue(int $invoiceId): void
    {
        Database::execute(
            "UPDATE invoices
             SET payment_status = 'vervallen',
                 updated_at = NOW()
             WHERE id = ? AND payment_status IN ('open', 'verstuurd', 'deels_betaald')",
            [$invoiceId]
        );
    }
}
