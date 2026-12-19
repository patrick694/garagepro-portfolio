<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Controllers\InvoiceController;
use GaragePro\Exceptions\ValidationException;
use GaragePro\Services\Invoice\InvoiceDataProvider;
use GaragePro\Services\InvoiceService;
use GaragePro\Services\OrderService;
use GaragePro\Services\PaymentBookingService;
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

    // ── GP-039: uitgifte via mail/CODA omzeilt issued_at/hash/ref ──

    /** @return array<string, mixed> */
    private function invoiceRow(int $id): array
    {
        return Database::fetchOne('SELECT * FROM invoices WHERE id = ?', [$id]) ?? [];
    }

    public function testGp039IssueInvoiceZetIssuedAtHashEnReferentie(): void
    {
        $id = $this->insertInvoice(['invoice_number' => '2026-0300']);
        Database::execute(
            'INSERT INTO invoice_lines
                (invoice_id, description, quantity, unit_price, vat_percentage)
             VALUES (?, ?, 1, 100, 21)',
            [$id, 'Arbeid']
        );
        InvoiceService::issueInvoice($id, 'verstuurd');
        $row = $this->invoiceRow($id);
        self::assertSame('verstuurd', $row['payment_status']);
        self::assertNotEmpty($row['issued_at']);
        self::assertNotEmpty($row['archive_hash']);
        self::assertSame(64, strlen((string) $row['archive_hash']));
        self::assertNotEmpty($row['structured_reference']);
        self::assertNotEmpty($row['sent_date']);
        // Idempotent: tweede uitgifte verandert hash/issued_at niet.
        InvoiceService::issueInvoice($id, 'verstuurd');
        $again = $this->invoiceRow($id);
        self::assertSame($row['archive_hash'], $again['archive_hash']);
        self::assertSame($row['issued_at'], $again['issued_at']);
        self::assertSame($row['structured_reference'], $again['structured_reference']);
    }

    public function testGp039IssueInvoiceWeigertCreditnotaBovenCapEnGeannuleerd(): void
    {
        $original = $this->insertInvoice([
            'invoice_number' => '2026-0310', 'payment_status' => 'verstuurd',
        ]);
        $credit = $this->insertInvoice([
            'invoice_number' => '2026-0311', 'type' => 'creditnota',
            'original_invoice_id' => $original,
            'subtotal' => 200.0, 'vat_amount' => 42.0, 'total' => 242.0,
        ]);
        try {
            InvoiceService::issueInvoice($credit, 'verstuurd');
            self::fail('creditnota boven cap mag niet uitgegeven worden');
        } catch (ValidationException) {
            self::assertSame('concept', $this->invoiceRow($credit)['payment_status']);
        }
        $cancelled = $this->insertInvoice([
            'invoice_number' => '2026-0312', 'payment_status' => 'geannuleerd',
        ]);
        $this->expectException(ValidationException::class);
        InvoiceService::issueInvoice($cancelled, 'verstuurd');
    }

    public function testGp039MarkAsSentGeeftUitMetHash(): void
    {
        $id = $this->insertInvoice(['invoice_number' => '2026-0320']);
        (new InvoiceDataProvider())->markAsSent($id);
        $row = $this->invoiceRow($id);
        self::assertSame('verstuurd', $row['payment_status']);
        self::assertNotEmpty($row['issued_at'], 'mail-uitgifte moet issued_at zetten');
        self::assertNotEmpty($row['archive_hash'], 'mail-uitgifte moet archive_hash zetten');
        self::assertNotEmpty($row['structured_reference']);
    }

    public function testGp039AlleUitgiftepadenDoorIssueInvoice(): void
    {
        $svc = $this->repoFile('src/Services/InvoiceService.php');
        self::assertStringContainsString('function issueInvoice', $svc);
        // sendEmail in dezelfde service geeft uit via issueInvoice.
        self::assertGreaterThanOrEqual(2, substr_count($svc, 'issueInvoice'));
        // GP-006: createFromWorkOrder zet structured_reference
        // expliciet op NULL bij aanmaak (OGM pas bij uitgifte).
        self::assertStringContainsString('structured_reference', $svc);
        // CODA loopt via PaymentBookingService::recalculate (GP-040),
        // die conceptfacturen uitgeeft via issueInvoice.
        $coda = $this->repoFile('src/Services/CodaService.php');
        self::assertStringContainsString('PaymentBookingService::recalculate', $coda);
        $booking = $this->repoFile('src/Services/PaymentBookingService.php');
        self::assertStringContainsString('InvoiceService::issueInvoice', $booking);
        $contract = $this->repoFile('src/Services/AutomationService.php');
        self::assertStringContainsString('structured_reference', $contract);
        $controller = $this->repoFile('src/Controllers/InvoiceController.php');
        self::assertStringContainsString('InvoiceService::issueInvoice', $controller);
    }

    // ── GP-040: betaalpaden kasboek inconsistent ───────────────────

    private function cashbookCount(string $reference): int
    {
        $row = Database::fetchOne(
            "SELECT COUNT(*) AS c FROM cashbook_entries
             WHERE reference = ? AND category = 'factuur_betaling'
               AND deleted_at IS NULL",
            [$reference]
        );
        return (int) ($row['c'] ?? 0);
    }

    public function testGp040BookPaidRemainingBoektKasboekEnIsIdempotent(): void
    {
        $id = $this->insertInvoice([
            'invoice_number' => '2026-0400', 'payment_status' => 'verstuurd',
        ]);
        $booked = PaymentBookingService::bookPaidRemaining($id, 'sepay');
        self::assertSame(121.0, $booked);
        $row = $this->invoiceRow($id);
        self::assertSame('betaald', $row['payment_status']);
        self::assertNotEmpty($row['paid_date']);
        self::assertSame(1, $this->cashbookCount('2026-0400'));
        // Tweede aanroep (Sepay-poll/handmatig dubbel) boekt niets bij.
        self::assertSame(0.0, PaymentBookingService::bookPaidRemaining($id, 'sepay'));
        self::assertSame(1, $this->cashbookCount('2026-0400'));
    }

    public function testGp040BookPaidRemainingBoektAlleenRestNaCodaDeelbetaling(): void
    {
        $id = $this->insertInvoice([
            'invoice_number' => '2026-0401', 'payment_status' => 'deels_betaald',
        ]);
        Database::execute(
            'INSERT INTO coda_transactions
                (amount, matched_invoice_id, is_reconciled, transaction_date)
             VALUES (50, ?, 1, ?)',
            [$id, '2026-12-10']
        );
        self::assertSame(71.0, PaymentBookingService::bookPaidRemaining($id, 'bank'));
        self::assertSame('betaald', $this->invoiceRow($id)['payment_status']);
    }

    public function testGp040HandmatigeKasboekregelEnSoftDeleteHerberekenenStatus(): void
    {
        $id = $this->insertInvoice(['invoice_number' => '2026-0402']);
        Database::execute(
            "INSERT INTO cashbook_entries
                (date, type, amount, description, category, reference, payment_method)
             VALUES ('2026-12-05', 'in', 121, 'Betaling', 'factuur_betaling',
                     '2026-0402', 'cash')"
        );
        $entryId = (int) Database::lastInsertId();
        PaymentBookingService::syncForCashbookEntry([
            'category' => 'factuur_betaling', 'reference' => '2026-0402',
        ]);
        $row = $this->invoiceRow($id);
        self::assertSame('betaald', $row['payment_status']);
        self::assertNotEmpty($row['issued_at'], 'betaling op concept geeft ook uit');
        self::assertNotEmpty($row['archive_hash']);
        // Soft-delete van de boeking draait de status terug.
        Database::execute(
            'UPDATE cashbook_entries SET deleted_at = ? WHERE id = ?',
            ['2026-12-06 10:00:00', $entryId]
        );
        PaymentBookingService::recalculate($id);
        $row = $this->invoiceRow($id);
        self::assertNotSame('betaald', $row['payment_status']);
        self::assertEmpty($row['paid_date']);
    }

    public function testGp040AlleBetaalpadenDoorBoekingsservice(): void
    {
        $sepay = $this->repoFile('src/Services/SepayService.php');
        self::assertStringContainsString('PaymentBookingService::bookPaidRemaining', $sepay);
        $cashbook = $this->repoFile('src/Controllers/CashbookController.php');
        self::assertStringContainsString('PaymentBookingService::syncForCashbookEntry', $cashbook);
        $controller = $this->repoFile('src/Controllers/InvoiceController.php');
        self::assertStringContainsString('PaymentBookingService::bookPaidRemaining', $controller);
        $coda = $this->repoFile('src/Services/CodaService.php');
        self::assertStringContainsString('PaymentBookingService::recalculate', $coda);
    }

    // ── GP-041: dubbele inkooporders bij gelijktijdigheid ──────────

    public function testGp041CreateFromWorkOrderClaimtAtomairEnHerhaaltNiet(): void
    {
        $this->db->exec(
            'CREATE TABLE workorder_lines (
                id INTEGER PRIMARY KEY, workorder_id INTEGER, type TEXT,
                description TEXT, quantity REAL, unit_price REAL,
                stock_item_id INTEGER, is_ordered INTEGER DEFAULT 0)'
        );
        $this->db->exec(
            'CREATE TABLE stock_items (
                id INTEGER PRIMARY KEY, part_code TEXT,
                supplier_id INTEGER, purchase_price REAL)'
        );
        $this->db->exec(
            'CREATE TABLE orders (
                id INTEGER PRIMARY KEY, order_number TEXT,
                supplier_id INTEGER, workorder_id INTEGER, status TEXT,
                subtotal REAL, vat_amount REAL, total_price REAL,
                vat_percentage REAL, notes TEXT,
                created_at TEXT, updated_at TEXT)'
        );
        $this->db->exec(
            'CREATE TABLE order_items (
                id INTEGER PRIMARY KEY, order_id INTEGER,
                stock_item_id INTEGER, part_code TEXT, part_name TEXT,
                quantity INTEGER, unit_price REAL, currency TEXT,
                supplier_part_code TEXT, notes TEXT,
                received_quantity INTEGER DEFAULT 0,
                is_on_workorder INTEGER, workorder_line_id INTEGER)'
        );
        $wo = $this->insertWorkorder('IN_PROGRESS');
        Database::execute(
            "INSERT INTO stock_items (id, part_code, supplier_id, purchase_price)
             VALUES (1, 'OIL-1', 7, 10), (2, 'FILT-1', 7, 5)"
        );
        Database::execute(
            "INSERT INTO workorder_lines
                (workorder_id, type, description, quantity, unit_price, stock_item_id, is_ordered)
             VALUES (?, 'onderdeel', 'Olie', 2, 20, 1, 0),
                    (?, 'onderdeel', 'Filter', 1, 12, 2, 0)",
            [$wo, $wo]
        );
        $service = new OrderService();
        $first = $service->createFromWorkOrder($wo);
        self::assertCount(1, $first);
        self::assertSame(2, $first[0]['items_count']);
        // Tweede (gelijktijdige/herhaalde) actie bestelt niets opnieuw.
        self::assertSame([], $service->createFromWorkOrder($wo));
        $orders = Database::fetchOne('SELECT COUNT(*) AS c FROM orders');
        $items = Database::fetchOne('SELECT COUNT(*) AS c FROM order_items');
        self::assertSame(1, (int) $orders['c']);
        self::assertSame(2, (int) $items['c']);
        $claimed = Database::fetchOne(
            'SELECT COUNT(*) AS c FROM workorder_lines WHERE is_ordered = 1'
        );
        self::assertSame(2, (int) $claimed['c']);
    }

    public function testGp041ClaimEnLockInBroncode(): void
    {
        $code = $this->repoFile('src/Services/OrderService.php');
        $method = substr($code, (int) strpos($code, 'function createFromWorkOrder'));
        $method = substr($method, 0, (int) strpos($method, 'function fetchWorkorderLines'));
        // Eén transactie + claim vóór order-aanmaak.
        self::assertStringContainsString('beginTx', $method);
        self::assertStringContainsString('claimWorkorderLines', $method);
        self::assertStringContainsString('commitTx', $method);
        // Claim is conditioneel (alleen is_ordered=0 -> 1).
        self::assertStringContainsString('is_ordered = 0', $code);
        self::assertMatchesRegularExpression(
            '/UPDATE workorder_lines SET is_ordered = 1 WHERE id = \? AND is_ordered = 0/',
            $code
        );
        // Werkorder-rij wordt gelockt om gelijktijdige acties te serialiseren.
        self::assertStringContainsString('lockWorkorderRow', $code);
    }
}
