<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Controllers\InvoiceController;
use GaragePro\Services\InvoiceService;
use GaragePro\Core\Database;
use PHPUnit\Framework\TestCase;

/**
 * Regressietests master-audit facturatie P1 GP-037 t/m GP-041.
 * Gedragstests draaien op SQLite in-memory (zelfde patroon als
 * Gp036053054Test); MySQL-specifieke delen (triggers/CHECKs) worden
 * op de migratiebestanden geassert en live op MariaDB geverifieerd.
 */
final class Gp037To041InvoiceTest extends TestCase
{
    private \PDO $db;
    private mixed $previousConnection = null;

    protected function setUp(): void
    {
        $this->db = new \PDO('sqlite::memory:');
        $this->db->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $this->db->setAttribute(\PDO::ATTR_DEFAULT_FETCH_MODE, \PDO::FETCH_ASSOC);
        $this->db->exec(
            'CREATE TABLE invoices (
                id INTEGER PRIMARY KEY, invoice_number TEXT, type TEXT,
                customer_id INTEGER, workorder_id INTEGER,
                subtotal REAL, vat_amount REAL, total REAL,
                payment_status TEXT, issue_date TEXT, due_date TEXT,
                paid_date TEXT, sent_date TEXT, payment_type TEXT,
                notes TEXT, service_date TEXT, vat_regime TEXT,
                original_invoice_id INTEGER, vin TEXT,
                structured_reference TEXT, issued_at TEXT,
                archive_hash TEXT, deleted_at TEXT,
                created_at TEXT, updated_at TEXT)'
        );
        $this->db->exec(
            'CREATE TABLE invoice_lines (
                id INTEGER PRIMARY KEY, invoice_id INTEGER,
                description TEXT, quantity REAL, unit_price REAL,
                vat_percentage REAL, created_at TEXT)'
        );
        $this->db->exec(
            'CREATE TABLE workorders (
                id INTEGER PRIMARY KEY, workorder_number TEXT,
                customer_id INTEGER, vehicle_id INTEGER, status TEXT,
                updated_at TEXT)'
        );
        $this->db->exec(
            'CREATE TABLE workorder_status_history (
                id INTEGER PRIMARY KEY, workorder_id INTEGER,
                from_status TEXT, to_status TEXT, transition_type TEXT,
                reason TEXT, changed_by INTEGER, changed_by_name TEXT,
                changed_by_role TEXT, created_at TEXT)'
        );
        $this->db->exec(
            'CREATE TABLE cashbook_entries (
                id INTEGER PRIMARY KEY, date TEXT, type TEXT,
                amount REAL, description TEXT, category TEXT,
                reference TEXT, payment_method TEXT,
                created_at TEXT, deleted_at TEXT)'
        );
        $this->db->exec(
            'CREATE TABLE coda_transactions (
                id INTEGER PRIMARY KEY, amount REAL,
                matched_invoice_id INTEGER, is_reconciled INTEGER,
                cashbook_entry_id INTEGER, transaction_date TEXT)'
        );
        $prop = new \ReflectionProperty(Database::class, 'connection');
        $this->previousConnection = $prop->getValue();
        $prop->setValue(null, $this->db);
    }

    protected function tearDown(): void
    {
        $prop = new \ReflectionProperty(Database::class, 'connection');
        $prop->setValue(null, $this->previousConnection);
    }

    private function repoFile(string $path): string
    {
        $full = dirname(__DIR__, 2) . '/' . $path;
        self::assertFileExists($full, $path . ' ontbreekt');
        return (string) file_get_contents($full);
    }

    private function insertInvoice(array $overrides = []): int
    {
        $row = array_merge([
            'invoice_number' => '2026-0001',
            'type' => 'factuur',
            'customer_id' => 1,
            'workorder_id' => null,
            'subtotal' => 100.0,
            'vat_amount' => 21.0,
            'total' => 121.0,
            'payment_status' => 'concept',
            'issue_date' => '2026-12-01',
            'due_date' => '2026-12-31',
            'vat_regime' => 'standaard',
        ], $overrides);
        $cols = implode(', ', array_keys($row));
        $marks = implode(', ', array_fill(0, count($row), '?'));
        Database::execute(
            "INSERT INTO invoices ({$cols}) VALUES ({$marks})",
            array_values($row)
        );
        return (int) Database::lastInsertId();
    }

    // ── GP-037: NULL-status/type omzeilt trigger + credit-cap ──────

    public function testGp037MigrationMaaktEnumsEnTotalenNotNullMetChecks(): void
    {
        $sql = $this->repoFile('database/migration_v48_invoice_null_hardening.sql');
        // Backfill vóór NOT NULL, zodat bestaande NULL-rijen migreren.
        self::assertStringContainsString("COALESCE(type, 'factuur')", $sql);
        self::assertStringContainsString("COALESCE(payment_status, 'concept')", $sql);
        self::assertMatchesRegularExpression(
            "/MODIFY type ENUM\\('factuur','creditnota','offerte'\\) NOT NULL DEFAULT 'factuur'/",
            $sql
        );
        self::assertMatchesRegularExpression(
            "/MODIFY payment_status ENUM\\([^)]*\\) NOT NULL DEFAULT 'concept'/",
            $sql
        );
        self::assertStringContainsString('chk_invoices_due_date', $sql);
        self::assertStringContainsString('due_date >= issue_date', $sql);
        self::assertStringContainsString('chk_workorders_km', $sql);
        self::assertStringContainsString('chk_workorders_hours', $sql);
        // Trigger telt NULL-status/type als actief (COALESCE), niet als
        // "niet geannuleerd = NULL dus onzichtbaar".
        self::assertStringContainsString("COALESCE(NEW.payment_status, 'concept')", $sql);
        self::assertStringContainsString("COALESCE(payment_status, 'concept') <> 'geannuleerd'", $sql);
        self::assertStringContainsString("COALESCE(type, 'factuur') = 'factuur'", $sql);
        // Verse installaties krijgen dezelfde hardening via docker_init.
        $init = $this->repoFile('database/docker_init.sql');
        self::assertStringContainsString('chk_invoices_due_date', $init);
        // MigrationRunner-marker zodat bestaande DB's v48 herkennen.
        $runner = $this->repoFile('src/Core/MigrationRunner.php');
        self::assertStringContainsString('migration_v48_invoice_null_hardening.sql', $runner);
    }

    public function testGp037CreditCapTeltNullStatusCreditnotaMee(): void
    {
        $original = $this->insertInvoice([
            'invoice_number' => '2026-0100',
            'payment_status' => 'verstuurd',
        ]);
        // Legacy/probe-rij: creditnota met NULL-status telt mee in de
        // cap; een tweede volledige creditnota mag er niet bovenop.
        $credit = $this->insertInvoice([
            'invoice_number' => '2026-0101',
            'type' => 'creditnota',
            'payment_status' => null,
            'original_invoice_id' => $original,
        ]);
        self::assertTrue(InvoiceController::creditCapStillOk($credit));
        $this->insertInvoice([
            'invoice_number' => '2026-0102',
            'type' => 'creditnota',
            'payment_status' => 'concept',
            'original_invoice_id' => $original,
        ]);
        self::assertFalse(
            InvoiceController::creditCapStillOk($credit),
            'NULL-status creditnota moet meetellen in de credit-cap'
        );
    }

    // ── GP-038: offerte op WO blokkeert facturatie + destroy-race ──

    private function insertWorkorder(string $status = 'COMPLETED'): int
    {
        Database::execute(
            'INSERT INTO workorders (workorder_number, customer_id, status)
             VALUES (?, 1, ?)',
            ['WO-TEST-' . random_int(1000, 999999), $status]
        );
        return (int) Database::lastInsertId();
    }

    private function workorderStatus(int $id): string
    {
        $row = Database::fetchOne('SELECT status FROM workorders WHERE id = ?', [$id]);
        return (string) ($row['status'] ?? '');
    }

    public function testGp038OfferteMarkeertWerkorderNietAlsGefactureerd(): void
    {
        $wo = $this->insertWorkorder();
        $this->insertInvoice([
            'invoice_number' => '2026-0200', 'type' => 'offerte',
            'workorder_id' => $wo,
        ]);
        InvoiceService::markWorkorderInvoiced($wo);
        self::assertSame(
            'COMPLETED',
            $this->workorderStatus($wo),
            'offerte mag de werkorder niet op INVOICED zetten'
        );
        // Met een echte actieve factuur markeert hij wel.
        $this->insertInvoice([
            'invoice_number' => '2026-0201', 'type' => 'factuur',
            'workorder_id' => $wo,
        ]);
        InvoiceService::markWorkorderInvoiced($wo);
        self::assertSame('INVOICED', $this->workorderStatus($wo));
    }

    public function testGp038ReleaseTeltAlleenActieveFacturen(): void
    {
        $wo = $this->insertWorkorder('INVOICED');
        $this->insertInvoice([
            'invoice_number' => '2026-0210', 'type' => 'offerte',
            'workorder_id' => $wo,
        ]);
        $this->insertInvoice([
            'invoice_number' => '2026-0211', 'type' => 'factuur',
            'workorder_id' => $wo, 'deleted_at' => '2026-12-02 10:00:00',
        ]);
        InvoiceService::releaseWorkorderIfNoActiveInvoice($wo);
        self::assertSame(
            'COMPLETED',
            $this->workorderStatus($wo),
            'offerte + soft-deleted factuur mogen release niet blokkeren'
        );

        $wo2 = $this->insertWorkorder('INVOICED');
        $this->insertInvoice([
            'invoice_number' => '2026-0212', 'type' => 'factuur',
            'workorder_id' => $wo2, 'payment_status' => 'verstuurd',
        ]);
        InvoiceService::releaseWorkorderIfNoActiveInvoice($wo2);
        self::assertSame('INVOICED', $this->workorderStatus($wo2));
    }

    public function testGp038StoreUpdateDestroyGuards(): void
    {
        $code = $this->repoFile('src/Controllers/InvoiceController.php');
        // Store: alleen type=factuur markeert de werkorder.
        self::assertStringContainsString(
            "if (!empty(\$data['workorder_id']) && \$data['type'] === 'factuur')",
            $code
        );
        // Update: type/klant vast zodra er een werkorder aan hangt.
        self::assertStringContainsString('werkorder-koppeling', $code);
        // Destroy: rij-lock + status-hercontrole binnen de transactie.
        $destroy = substr($code, (int) strpos($code, 'function destroy'));
        $destroy = substr($destroy, 0, (int) strpos($destroy, 'function recalculateTotals'));
        self::assertStringContainsString('FOR UPDATE', $destroy);
        self::assertStringContainsString("'concept'", $destroy);
    }
}
