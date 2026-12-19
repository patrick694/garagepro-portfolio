<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Core\Database;
use GaragePro\Exceptions\ValidationException;
use GaragePro\Services\InvoiceService;
use GaragePro\Services\PaymentBookingService;
use GaragePro\Services\WorkorderService;
use PHPUnit\Framework\TestCase;

/**
 * Regressietests UX P1 GP-080 t/m GP-083 (backend-deel).
 *
 * GP-080 correctie: werkorderkop niet meer stil wijzigen na
 *        facturatie/annulering; betaling terugdraaien met
 *        kasboek-correctie + audit + idempotentie.
 * GP-082 dossier-afsluiting: DELIVERED + checklist (batch 2).
 * GP-083 factureren alleen vanuit COMPLETED (en DELIVERED, batch 2),
 *        nooit vanuit OPEN/GEANNULEERD.
 *
 * Gedragstests op SQLite in-memory (zelfde patroon als
 * Gp037To041InvoiceTest); migratie/demo-matrix via bestandsasserties.
 */
final class Gp080To083UxTest extends TestCase
{
    private \PDO $db;
    private mixed $previousConnection = null;

    protected function setUp(): void
    {
        // Pdo\Sqlite (PHP 8.4+) i.p.v. de in 8.5 deprecated
        // PDO::sqliteCreateFunction() (zelfde patroon als
        // RemainingPointsTest).
        $this->db = class_exists(\Pdo\Sqlite::class)
            ? new \Pdo\Sqlite('sqlite::memory:')
            : new \PDO('sqlite::memory:');
        $this->db->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $this->db->setAttribute(\PDO::ATTR_DEFAULT_FETCH_MODE, \PDO::FETCH_ASSOC);
        if ($this->db instanceof \Pdo\Sqlite) {
            $this->db->createFunction('NOW', static fn(): string => date('Y-m-d H:i:s'));
            $this->db->createFunction('CURDATE', static fn(): string => date('Y-m-d'));
        } else {
            $this->db->sqliteCreateFunction('NOW', static fn(): string => date('Y-m-d H:i:s'));
            $this->db->sqliteCreateFunction('CURDATE', static fn(): string => date('Y-m-d'));
        }
        $this->db->exec('CREATE TABLE customers (id INTEGER PRIMARY KEY, name TEXT, email TEXT, phone TEXT)');
        $this->db->exec(
            'CREATE TABLE vehicles (id INTEGER PRIMARY KEY, customer_id INTEGER,
                license_plate TEXT, vin TEXT, make TEXT, model TEXT, is_active INTEGER DEFAULT 1)'
        );
        $this->db->exec(
            'CREATE TABLE workorders (
                id INTEGER PRIMARY KEY, workorder_number TEXT,
                customer_id INTEGER, customer_name TEXT, vehicle_id INTEGER,
                vehicle_info TEXT, description TEXT, status TEXT, priority TEXT,
                assigned_to INTEGER, monteur_name TEXT,
                estimated_hours REAL, actual_hours REAL,
                estimated_cost REAL, actual_cost REAL,
                start_date TEXT, planned_date TEXT,
                estimated_completion_date TEXT, actual_completion_date TEXT,
                completed_date TEXT, delivered_at TEXT, notes TEXT, km_in INTEGER, km_out INTEGER,
                pending_approval INTEGER DEFAULT 0,
                created_at TEXT, updated_at TEXT)'
        );
        $this->db->exec(
            'CREATE TABLE workorder_lines (
                id INTEGER PRIMARY KEY, workorder_id INTEGER, type TEXT,
                description TEXT, quantity REAL, unit_price REAL,
                vat_percentage REAL, stock_item_id INTEGER, from_stock INTEGER DEFAULT 0)'
        );
        $this->db->exec(
            'CREATE TABLE time_entries (
                id INTEGER PRIMARY KEY, workorder_id INTEGER,
                total_hours REAL, status TEXT)'
        );
        $this->db->exec(
            'CREATE TABLE invoices (
                id INTEGER PRIMARY KEY, invoice_number TEXT, type TEXT,
                customer_id INTEGER, workorder_id INTEGER,
                subtotal REAL, vat_amount REAL, total REAL,
                payment_status TEXT, issue_date TEXT, due_date TEXT,
                paid_date TEXT, sent_date TEXT, payment_type TEXT,
                notes TEXT, vat_regime TEXT, original_invoice_id INTEGER,
                vin TEXT, structured_reference TEXT, issued_at TEXT,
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
        $this->db->exec(
            'CREATE TABLE workorder_status_history (
                id INTEGER PRIMARY KEY, workorder_id INTEGER,
                from_status TEXT, to_status TEXT, transition_type TEXT,
                reason TEXT, changed_by INTEGER, changed_by_name TEXT,
                changed_by_role TEXT, created_at TEXT)'
        );
        $this->db->exec(
            'CREATE TABLE security_audit_log (
                id INTEGER PRIMARY KEY, actor_user_id INTEGER,
                target_user_id INTEGER, action TEXT, details_json TEXT,
                ip_address TEXT, created_at TEXT)'
        );
        $this->db->exec(
            'CREATE TABLE carpass_observations (
                id INTEGER PRIMARY KEY, workorder_id INTEGER, status TEXT)'
        );
        $this->db->exec(
            'CREATE TABLE garage_register (
                id INTEGER PRIMARY KEY, license_plate TEXT,
                chassis_number TEXT, date_in TEXT, date_out TEXT)'
        );
        $this->db->exec(
            'CREATE TABLE workorder_revisions (
                id INTEGER PRIMARY KEY, workorder_id INTEGER, status TEXT)'
        );
        $this->db->exec("INSERT INTO customers (id, name) VALUES (1, 'Klant Een'), (2, 'Klant Twee')");
        $this->db->exec(
            "INSERT INTO vehicles (id, customer_id, license_plate, vin, make, model)
             VALUES (1, 1, '1-AAA-111', NULL, 'Merk', 'Model'),
                    (2, 1, '1-BBB-222', NULL, 'Merk', 'Ander'),
                    (3, 2, '1-CCC-333', NULL, 'Merk', 'Derde')"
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

    private function insertWorkorder(string $status, array $overrides = []): int
    {
        $row = array_merge([
            'workorder_number' => 'WO-2026-0001',
            'customer_id' => 1,
            'vehicle_id' => 1,
            'description' => 'Remmen vervangen',
            'status' => $status,
            'priority' => 'MEDIUM',
            'km_in' => 100000,
        ], $overrides);
        $cols = implode(', ', array_keys($row));
        $marks = implode(', ', array_fill(0, count($row), '?'));
        Database::execute("INSERT INTO workorders ({$cols}) VALUES ({$marks})", array_values($row));
        return (int) Database::lastInsertId();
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
            'payment_status' => 'betaald',
            'issue_date' => '2026-12-01',
            'due_date' => '2099-12-31',
            'sent_date' => '2026-12-02',
            'paid_date' => '2026-12-03',
            'payment_type' => 'contant',
            'vat_regime' => 'standaard',
        ], $overrides);
        $cols = implode(', ', array_keys($row));
        $marks = implode(', ', array_fill(0, count($row), '?'));
        Database::execute("INSERT INTO invoices ({$cols}) VALUES ({$marks})", array_values($row));
        return (int) Database::lastInsertId();
    }

    private function bookCashbook(string $type, float $amount, string $reference = '2026-0001'): void
    {
        Database::execute(
            "INSERT INTO cashbook_entries
                (date, type, amount, description, category, reference, payment_method, created_at)
             VALUES ('2026-12-03', ?, ?, 'Betaling factuur', 'factuur_betaling', ?, 'contant', '2026-12-03 10:00:00')",
            [$type, $amount, $reference]
        );
    }

    // ── GP-080: werkorderkop-correctie met guards ─────────────────

    public function testWorkorderHeaderEditableBeforeInvoicing(): void
    {
        $wo = $this->insertWorkorder('COMPLETED');
        (new WorkorderService())->update($wo, [
            'description' => 'Remmen en schijven vervangen',
            'km_in' => 100050,
            'vehicle_id' => 2,
        ], ['user_id' => 1, 'name' => 'Test', 'role' => 'admin']);
        $row = Database::fetchOne('SELECT * FROM workorders WHERE id = ?', [$wo]);
        self::assertSame('Remmen en schijven vervangen', $row['description']);
        self::assertSame(100050, (int) $row['km_in']);
        self::assertSame(2, (int) $row['vehicle_id']);
    }

    public function testWorkorderHeaderLockedAfterInvoicingExceptNotes(): void
    {
        $wo = $this->insertWorkorder('INVOICED');
        $svc = new WorkorderService();
        $user = ['user_id' => 1, 'name' => 'Test', 'role' => 'admin'];
        foreach (
            [
            ['description' => 'Achteraf herschreven'],
            ['km_in' => 99999],
            ['vehicle_id' => 2],
            ['customer_id' => 2],
            ['assigned_to' => 7],
            ] as $change
        ) {
            try {
                $svc->update($wo, $change, $user);
                self::fail('INVOICED-werkorderkop wijziging moet geweigerd worden: '
                    . json_encode($change));
            } catch (ValidationException) {
                self::addToAssertionCount(1);
            }
        }
        // Ongewijzigde velden meesturen (frontend stuurt vaak het hele
        // object) en notities blijven toegestaan.
        $svc->update($wo, [
            'description' => 'Remmen vervangen',
            'vehicle_id' => 1,
            'notes' => 'Klant belde na aflevering',
        ], $user);
        $row = Database::fetchOne('SELECT * FROM workorders WHERE id = ?', [$wo]);
        self::assertSame('Klant belde na aflevering', $row['notes']);
        self::assertSame('Remmen vervangen', $row['description']);
    }

    public function testWorkorderHeaderLockedAfterCancellation(): void
    {
        $wo = $this->insertWorkorder('CANCELLED');
        $this->expectException(ValidationException::class);
        (new WorkorderService())->update($wo, ['description' => 'Toch wijzigen'], [
            'user_id' => 1, 'name' => 'Test', 'role' => 'admin',
        ]);
    }

    // ── GP-080: betaling terugdraaien ─────────────────────────────

    public function testReversePaymentBooksCorrectionAuditAndReopens(): void
    {
        $id = $this->insertInvoice();
        $this->bookCashbook('in', 121.0);
        $result = PaymentBookingService::reversePayment($id, 'Verkeerd betaalmiddel', 9);
        self::assertSame(121.0, $result['reversed_amount']);
        self::assertFalse($result['already_reversed']);
        self::assertSame('verstuurd', $result['payment_status']);
        $invoice = Database::fetchOne('SELECT * FROM invoices WHERE id = ?', [$id]);
        self::assertSame('verstuurd', $invoice['payment_status']);
        self::assertNull($invoice['paid_date']);
        $correction = Database::fetchOne(
            "SELECT * FROM cashbook_entries WHERE type = 'uit' AND reference = '2026-0001'"
        );
        self::assertNotNull($correction);
        self::assertSame(121.0, (float) $correction['amount']);
        self::assertStringContainsString('Verkeerd betaalmiddel', (string) $correction['description']);
        $audit = Database::fetchOne(
            "SELECT * FROM security_audit_log WHERE action = 'invoice_payment_reversed'"
        );
        self::assertNotNull($audit);
        self::assertSame(9, (int) $audit['actor_user_id']);
        self::assertStringContainsString('Verkeerd betaalmiddel', (string) $audit['details_json']);
    }

    public function testReversePaymentIsIdempotent(): void
    {
        $id = $this->insertInvoice();
        $this->bookCashbook('in', 121.0);
        PaymentBookingService::reversePayment($id, 'Per ongeluk betaald', 9);
        $again = PaymentBookingService::reversePayment($id, 'Per ongeluk betaald', 9);
        self::assertTrue($again['already_reversed']);
        self::assertSame(0.0, $again['reversed_amount']);
        $count = Database::fetchOne(
            "SELECT COUNT(*) AS c FROM cashbook_entries WHERE type = 'uit'"
        );
        self::assertSame(1, (int) $count['c'], 'geen tweede correctieboeking');
    }

    public function testReversePartialPayment(): void
    {
        $id = $this->insertInvoice(['payment_status' => 'deels_betaald', 'paid_date' => null]);
        $this->bookCashbook('in', 50.0);
        $result = PaymentBookingService::reversePayment($id, 'Deelbetaling was van andere klant', 9);
        self::assertSame(50.0, $result['reversed_amount']);
        self::assertSame('verstuurd', $result['payment_status']);
    }

    public function testReversePaymentRefusesUnpaidCancelledAndCoda(): void
    {
        $open = $this->insertInvoice([
            'invoice_number' => '2026-0002', 'payment_status' => 'verstuurd', 'paid_date' => null,
        ]);
        try {
            PaymentBookingService::reversePayment($open, 'Reden', 9);
            self::fail('onbetaalde factuur terugdraaien moet geweigerd worden');
        } catch (ValidationException) {
            self::addToAssertionCount(1);
        }
        $cancelled = $this->insertInvoice([
            'invoice_number' => '2026-0003', 'payment_status' => 'geannuleerd',
        ]);
        try {
            PaymentBookingService::reversePayment($cancelled, 'Reden', 9);
            self::fail('geannuleerde factuur terugdraaien moet geweigerd worden');
        } catch (ValidationException) {
            self::addToAssertionCount(1);
        }
        $coda = $this->insertInvoice(['invoice_number' => '2026-0004']);
        Database::execute(
            'INSERT INTO coda_transactions
                (amount, matched_invoice_id, is_reconciled, transaction_date)
             VALUES (121.0, ?, 1, ?)',
            [$coda, '2026-12-03']
        );
        try {
            PaymentBookingService::reversePayment($coda, 'Reden', 9);
            self::fail('CODA-betaling terugdraaien moet geweigerd worden');
        } catch (ValidationException $e) {
            self::assertStringContainsString('CODA', $e->getMessage());
        }
        // Reden is verplicht (auditspoor).
        $paid = $this->insertInvoice(['invoice_number' => '2026-0005']);
        $this->expectException(ValidationException::class);
        PaymentBookingService::reversePayment($paid, '  ', 9);
    }

    public function testReversePaymentRouteClassifiedInDemoMatrix(): void
    {
        $routes = $this->repoFile('routes/invoices.php');
        self::assertStringContainsString(
            "'/api/v1/invoices/{id}/reverse-payment'",
            $routes
        );
        $matrix = $this->repoFile('tests/Unit/HardcoreDemoModeTest.php');
        self::assertStringContainsString(
            "'POST /api/v1/invoices/{id}/reverse-payment' => 'allowed'",
            $matrix
        );
    }

    // ── GP-083: factureren alleen vanuit toegestane status ────────

    public function testInvoiceFromWorkorderRefusedUnlessCompleted(): void
    {
        foreach (['OPEN', 'IN_PROGRESS', 'WAITING_PARTS', 'CANCELLED', 'INVOICED'] as $status) {
            $wo = $this->insertWorkorder($status, [
                'workorder_number' => 'WO-2026-' . $status,
            ]);
            Database::execute(
                "INSERT INTO workorder_lines
                    (workorder_id, type, description, quantity, unit_price, vat_percentage)
                 VALUES (?, 'arbeid', 'Werk', 1, 100, 21)",
                [$wo]
            );
            try {
                (new InvoiceService())->createFromWorkOrder($wo);
                self::fail("factureren vanuit {$status} moet geweigerd worden (422)");
            } catch (ValidationException) {
                self::addToAssertionCount(1);
            }
        }
        $count = Database::fetchOne('SELECT COUNT(*) AS c FROM invoices');
        self::assertSame(0, (int) $count['c'], 'geen factuur aangemaakt vanuit foute status');
    }

    public function testInvoiceFromCompletedWorkorderStillWorks(): void
    {
        $wo = $this->insertWorkorder('COMPLETED');
        Database::execute(
            "INSERT INTO workorder_lines
                (workorder_id, type, description, quantity, unit_price, vat_percentage)
             VALUES (?, 'arbeid', 'Werk', 1, 100, 21)",
            [$wo]
        );
        $result = (new InvoiceService())->createFromWorkOrder($wo);
        self::assertSame(121.0, (float) $result['invoice']['total']);
        $row = Database::fetchOne('SELECT status FROM workorders WHERE id = ?', [$wo]);
        self::assertSame('INVOICED', $row['status']);
    }

    // ── GP-082: dossier-afsluiting / aflevering ───────────────────

    public function testClosureChecklistShowsOpenItems(): void
    {
        $wo = $this->insertWorkorder('COMPLETED');
        $checklist = (new WorkorderService())->closureChecklist($wo);
        self::assertSame($wo, $checklist['workorder_id']);
        self::assertSame('COMPLETED', $checklist['status']);
        $byKey = [];
        foreach ($checklist['items'] as $item) {
            $byKey[$item['key']] = $item['ok'];
        }
        self::assertTrue($byKey['work_completed']);
        self::assertFalse($byKey['invoice_created']);
        self::assertFalse($byKey['invoice_paid']);
        self::assertFalse($byKey['km_out_recorded']);
        self::assertFalse($byKey['carpass_processed']);
        self::assertFalse($byKey['register_entry']);
        self::assertTrue($byKey['no_pending_revisions']);
        self::assertFalse($checklist['all_ok']);
        self::assertContains('invoice_paid', $checklist['open_items']);
    }

    public function testDeliverRequiresAcknowledgeForOpenItems(): void
    {
        $wo = $this->insertWorkorder('INVOICED');
        $this->insertInvoice(['workorder_id' => $wo]);
        $svc = new WorkorderService();
        $user = ['user_id' => 1, 'name' => 'Test', 'role' => 'admin'];
        try {
            $svc->deliver($wo, 100120, false, $user);
            self::fail('afleveren met openstaande punten zonder bevestiging moet geweigerd worden');
        } catch (ValidationException $e) {
            self::assertStringContainsString('carpass_processed', $e->getMessage());
        }
        $result = $svc->deliver($wo, 100120, true, $user);
        self::assertSame('DELIVERED', $result['status']);
        self::assertFalse($result['already_delivered']);
        $row = Database::fetchOne('SELECT * FROM workorders WHERE id = ?', [$wo]);
        self::assertSame('DELIVERED', $row['status']);
        self::assertSame(100120, (int) $row['km_out']);
        self::assertNotEmpty($row['delivered_at']);
        $history = Database::fetchOne(
            "SELECT * FROM workorder_status_history WHERE workorder_id = ? AND to_status = 'DELIVERED'",
            [$wo]
        );
        self::assertNotNull($history);
        // Idempotent: opnieuw afleveren wijzigt niets.
        $again = $svc->deliver($wo, 100130, true, $user);
        self::assertTrue($again['already_delivered']);
        $row = Database::fetchOne('SELECT km_out FROM workorders WHERE id = ?', [$wo]);
        self::assertSame(100120, (int) $row['km_out']);
    }

    public function testDeliverRefusedFromOpenOrCancelledAndBadKm(): void
    {
        $svc = new WorkorderService();
        $user = ['user_id' => 1, 'name' => 'Test', 'role' => 'admin'];
        foreach (['OPEN', 'IN_PROGRESS', 'CANCELLED'] as $status) {
            $wo = $this->insertWorkorder($status, ['workorder_number' => 'WO-' . $status]);
            try {
                $svc->deliver($wo, 100120, true, $user);
                self::fail("afleveren vanuit {$status} moet geweigerd worden");
            } catch (ValidationException) {
                self::addToAssertionCount(1);
            }
        }
        $wo = $this->insertWorkorder('COMPLETED', ['workorder_number' => 'WO-KM']);
        $this->expectException(ValidationException::class);
        $svc->deliver($wo, 99999, true, $user);
    }

    public function testInvoiceFromDeliveredWorkorderKeepsDelivered(): void
    {
        $wo = $this->insertWorkorder('DELIVERED', ['delivered_at' => '2026-12-19 10:00:00']);
        Database::execute(
            "INSERT INTO workorder_lines
                (workorder_id, type, description, quantity, unit_price, vat_percentage)
             VALUES (?, 'arbeid', 'Werk', 1, 100, 21)",
            [$wo]
        );
        $result = (new InvoiceService())->createFromWorkOrder($wo);
        self::assertSame(121.0, (float) $result['invoice']['total']);
        $row = Database::fetchOne('SELECT status FROM workorders WHERE id = ?', [$wo]);
        self::assertSame('DELIVERED', $row['status'], 'geen statusregressie na facturatie');
    }

    public function testDeliveredMigrationAndRoutesClassified(): void
    {
        $migration = $this->repoFile('database/migration_v51_delivered_status.sql');
        self::assertStringContainsString('DELIVERED', $migration);
        self::assertStringContainsString('status_definitions', $migration);
        self::assertStringContainsString('delivered_at', $migration);
        foreach (['database/docker_init.sql', 'database/prod_init.sql'] as $init) {
            self::assertStringContainsString(
                'migration_v51_delivered_status.sql',
                $this->repoFile($init),
                $init
            );
        }
        $routes = $this->repoFile('routes/workorders.php');
        self::assertStringContainsString("'/api/v1/workorders/{id}/closure-checklist'", $routes);
        self::assertStringContainsString("'/api/v1/workorders/{id}/deliver'", $routes);
        $matrix = $this->repoFile('tests/Unit/HardcoreDemoModeTest.php');
        self::assertStringContainsString(
            "'GET /api/v1/workorders/{id}/closure-checklist' => 'allowed'",
            $matrix
        );
        self::assertStringContainsString(
            "'POST /api/v1/workorders/{id}/deliver' => 'allowed'",
            $matrix
        );
    }

    public function testWorkorderResponseCarriesRegisterStatus(): void
    {
        // GP-082: checklist-registerpunt in de UI leest register_status
        // van de WO-response; match op kenteken én op VIN, geen
        // vals groen zonder register-entry.
        Database::execute(
            'INSERT INTO garage_register (license_plate, chassis_number) VALUES (?, ?)',
            ['1-AAA-111', null]
        );
        Database::execute("UPDATE vehicles SET vin = 'WP0ZZZ99ZTS392124' WHERE id = 3");
        Database::execute(
            'INSERT INTO garage_register (license_plate, chassis_number) VALUES (?, ?)',
            ['9-ZZZ-999', 'WP0ZZZ99ZTS392124']
        );
        $withPlate = $this->insertWorkorder('COMPLETED', ['workorder_number' => 'WO-REG-1']);
        $without = $this->insertWorkorder('COMPLETED', [
            'workorder_number' => 'WO-REG-2', 'vehicle_id' => 2,
        ]);
        $withVin = $this->insertWorkorder('COMPLETED', [
            'workorder_number' => 'WO-REG-3', 'vehicle_id' => 3, 'customer_id' => 2,
        ]);
        $svc = new WorkorderService();
        self::assertTrue($svc->findByIdWithRelations($withPlate)['register_status']);
        self::assertFalse($svc->findByIdWithRelations($without)['register_status']);
        self::assertTrue($svc->findByIdWithRelations($withVin)['register_status']);
        $list = $svc->listWithRelations(1, 50);
        $byId = [];
        foreach ($list['items'] as $item) {
            $byId[(int) $item['id']] = $item['register_status'];
        }
        self::assertTrue($byId[$withPlate]);
        self::assertFalse($byId[$without]);
        self::assertTrue($byId[$withVin]);
    }

    public function testPutStatusDeliveredIsConfirmedDeliveryPath(): void
    {
        $wo = $this->insertWorkorder('INVOICED', ['workorder_number' => 'WO-PUT']);
        $result = (new WorkorderService())->update($wo, [
            'status' => 'DELIVERED',
            'km_out' => 100150,
        ], ['user_id' => 1, 'name' => 'Test', 'role' => 'admin']);
        self::assertSame('DELIVERED', $result['status'] ?? null);
        $row = Database::fetchOne('SELECT * FROM workorders WHERE id = ?', [$wo]);
        self::assertSame('DELIVERED', $row['status']);
        self::assertSame(100150, (int) $row['km_out']);
        self::assertNotEmpty($row['delivered_at']);
    }
}
