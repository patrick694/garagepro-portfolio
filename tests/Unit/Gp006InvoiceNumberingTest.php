<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Controllers\InvoiceController;
use GaragePro\Core\Database;
use GaragePro\Services\BelgianInvoice;
use GaragePro\Services\Invoice\InvoiceEmailRenderer;
use GaragePro\Services\Invoice\InvoicePdfService;
use GaragePro\Services\InvoiceService;
use GaragePro\Services\PaymentLinkService;
use PHPUnit\Framework\TestCase;

/**
 * GP-006: een conceptfactuur kreeg al bij aanmaak een definitief
 * factuurnummer (+ OGM), zodat verwijderen van het concept een gat
 * in de opeenvolgende nummering liet. Definitief nummer en OGM
 * worden nu pas bij uitgifte (of prepareIssue voor het
 * maildocument) toegekend; een concept toont CONCEPT-<id>.
 * Gedragstests op SQLite in-memory (zelfde patroon als
 * Gp037To041InvoiceTest); aanmaakpaden die MySQL-locks gebruiken
 * worden op broncode geassert en live op MariaDB geverifieerd.
 */
final class Gp006InvoiceNumberingTest extends TestCase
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
                buyer_reference TEXT, purchase_order_reference TEXT,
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
            'CREATE TABLE company_settings (
                id INTEGER PRIMARY KEY, invoice_prefix TEXT)'
        );
        $this->db->exec(
            "INSERT INTO company_settings (id, invoice_prefix) VALUES (1, 'F-')"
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

    private function year(): string
    {
        return date('Y');
    }

    /** Concept zoals de aanmaakpaden het na de fix opslaan. */
    private function insertConcept(array $overrides = []): int
    {
        $id = $this->insertInvoice(array_merge(
            ['invoice_number' => 'TMP-' . bin2hex(random_bytes(6))],
            $overrides
        ));
        if (!isset($overrides['invoice_number'])) {
            Database::execute(
                'UPDATE invoices SET invoice_number = ? WHERE id = ?',
                ['CONCEPT-' . $id, $id]
            );
        }
        return $id;
    }

    private function insertInvoice(array $overrides = []): int
    {
        $row = array_merge([
            'invoice_number' => 'F-' . $this->year() . '-0001',
            'type' => 'factuur',
            'customer_id' => 1,
            'workorder_id' => null,
            'subtotal' => 100.0,
            'vat_amount' => 21.0,
            'total' => 121.0,
            'payment_status' => 'concept',
            'issue_date' => $this->year() . '-01-15',
            'due_date' => $this->year() . '-02-14',
            'vat_regime' => 'standaard',
            'structured_reference' => null,
        ], $overrides);
        $cols = implode(', ', array_keys($row));
        $marks = implode(', ', array_fill(0, count($row), '?'));
        Database::execute(
            "INSERT INTO invoices ({$cols}) VALUES ({$marks})",
            array_values($row)
        );
        return (int) Database::lastInsertId();
    }

    /** @return array<string, mixed> */
    private function row(int $id): array
    {
        return Database::fetchOne(
            'SELECT * FROM invoices WHERE id = ?',
            [$id]
        ) ?? [];
    }

    // ── Kern: verwijderd concept laat geen gat ────────────────────

    public function testVerwijderdConceptLaatGeenGatInNummering(): void
    {
        // Bestaande uitgegeven reeks (zoals de demo-seed 0101-0103).
        foreach ([101 => 'betaald', 102 => 'open', 103 => 'vervallen'] as $seq => $status) {
            $this->insertInvoice([
                'invoice_number' => 'F-' . $this->year() . '-0' . $seq,
                'payment_status' => $status,
                'structured_reference' => BelgianInvoice::structuredReference($seq),
            ]);
        }
        $verwijderd = $this->insertConcept();
        self::assertSame('CONCEPT-' . $verwijderd, $this->row($verwijderd)['invoice_number']);
        self::assertEmpty($this->row($verwijderd)['structured_reference']);
        // Destroy van een ongenummerd concept = hard delete.
        Database::execute('DELETE FROM invoices WHERE id = ?', [$verwijderd]);

        $volgende = $this->insertConcept();
        InvoiceService::issueInvoice($volgende, 'open');
        $row = $this->row($volgende);
        self::assertSame(
            'F-' . $this->year() . '-0104',
            $row['invoice_number'],
            'volgende uitgegeven factuur moet aansluiten op 0103, zonder gat'
        );
        self::assertSame(
            BelgianInvoice::structuredReference($volgende),
            $row['structured_reference']
        );
        $numbers = array_column(
            Database::fetchAll(
                "SELECT invoice_number FROM invoices
                 WHERE payment_status <> 'concept' ORDER BY invoice_number"
            ),
            'invoice_number'
        );
        $check = BelgianInvoice::numberingCheck(array_map('strval', $numbers));
        self::assertSame([], $check['gaps']);
        self::assertSame([], $check['duplicates']);
    }

    public function testConceptHeeftGeenDefinitiefNummerOfOgm(): void
    {
        $id = $this->insertConcept();
        $invoice = $this->row($id);
        $invoice['customer'] = ['company_name' => 'Test BV'];
        $invoice['lines'] = [[
            'description' => 'Arbeid', 'quantity' => 1,
            'unit_price' => 100, 'vat_percentage' => 21,
        ]];
        $bedrijf = [
            'naam' => 'Garage Test', 'iban' => 'BE68539007547034',
            'bic' => 'BBRUBEBB', 'btw' => 'BE0123456789',
            'kbo' => '0123456789',
        ];
        $legal = InvoiceController::legalData($invoice, $bedrijf);
        self::assertSame('CONCEPT-' . $id, $legal['invoice_number']);
        self::assertEmpty(
            $legal['structured_reference'],
            'concept mag geen OGM tonen in legal-data'
        );
        self::assertNull($legal['epc_payload'], 'concept mag geen EPC-QR tonen');

        $payload = PaymentLinkService::publicPayload($this->row($id), [
            'company_name' => 'Garage Test', 'iban' => 'BE68539007547034',
            'bic' => 'BBRUBEBB',
        ]);
        self::assertSame('CONCEPT-' . $id, $payload['invoice_number']);
        self::assertEmpty($payload['structured_communication']);
        self::assertSame(0.0, $payload['amount_due']);
        self::assertNull($payload['epc_payload']);

        $html = (new InvoicePdfService(new InvoiceEmailRenderer()))
            ->renderHtml($invoice, $bedrijf + [
                'rechtsvorm' => '', 'adres' => '', 'postcode' => '',
                'stad' => '', 'tel' => '', 'email' => '',
            ], 'Factuur');
        self::assertStringContainsString('CONCEPT-' . $id, $html);
        self::assertStringNotContainsString(
            '+++',
            $html,
            'concept-PDF mag geen OGM bevatten'
        );
    }

    public function testUitgifteKentNummerEnOgmToeEnIsIdempotent(): void
    {
        $id = $this->insertConcept();
        // Handmatige kasboekboeking op de concept-aanduiding moet
        // meeverhuizen naar het definitieve nummer, anders raakt
        // de betaalstatus-reconciliatie haar kwijt.
        Database::execute(
            "INSERT INTO cashbook_entries
                (date, type, amount, description, category, reference)
             VALUES (?, 'in', 121, 'Betaling', 'factuur_betaling', ?)",
            [$this->year() . '-01-20', 'CONCEPT-' . $id]
        );
        InvoiceService::issueInvoice($id, 'verstuurd');
        $row = $this->row($id);
        self::assertSame('F-' . $this->year() . '-0001', $row['invoice_number']);
        $entry = Database::fetchOne('SELECT reference FROM cashbook_entries');
        self::assertSame($row['invoice_number'], $entry['reference'] ?? null);
        self::assertTrue(BelgianInvoice::isValidStructuredReference(
            (string) $row['structured_reference']
        ));
        self::assertNotEmpty($row['issued_at']);
        self::assertNotEmpty($row['archive_hash']);

        // Dubbele uitgifte: geen nieuw nummer, geen nieuwe OGM/hash.
        InvoiceService::issueInvoice($id, 'verstuurd');
        $again = $this->row($id);
        self::assertSame($row['invoice_number'], $again['invoice_number']);
        self::assertSame($row['structured_reference'], $again['structured_reference']);
        self::assertSame($row['archive_hash'], $again['archive_hash']);
        self::assertSame($row['issued_at'], $again['issued_at']);
    }

    public function testPrepareIssueKentNummerToeVoorMaildocument(): void
    {
        // Mail bouwt PDF/onderwerp vóór de statuswissel; het nummer
        // moet dan al definitief zijn, anders staat CONCEPT-<id> op
        // de verstuurde factuur.
        $id = $this->insertConcept();
        $prepared = InvoiceService::prepareIssue($id);
        self::assertSame('concept', $prepared['payment_status']);
        self::assertSame(
            'F-' . $this->year() . '-0001',
            $prepared['invoice_number']
        );
        self::assertNotEmpty($prepared['structured_reference']);
        // Herhaald voorbereiden kent geen tweede nummer toe.
        $again = InvoiceService::prepareIssue($id);
        self::assertSame($prepared['invoice_number'], $again['invoice_number']);
        self::assertSame(
            $prepared['structured_reference'],
            $again['structured_reference']
        );
        InvoiceService::issueInvoice($id, 'verstuurd');
        self::assertSame(
            $prepared['invoice_number'],
            $this->row($id)['invoice_number']
        );
    }

    public function testCreditnotaKrijgtNummerPasBijUitgifte(): void
    {
        $original = $this->insertInvoice([
            'invoice_number' => 'F-' . $this->year() . '-0101',
            'payment_status' => 'verstuurd',
            'structured_reference' => BelgianInvoice::structuredReference(101),
        ]);
        $credit = $this->insertConcept([
            'type' => 'creditnota',
            'original_invoice_id' => $original,
        ]);
        self::assertSame('CONCEPT-' . $credit, $this->row($credit)['invoice_number']);
        self::assertEmpty($this->row($credit)['structured_reference']);
        InvoiceService::issueInvoice($credit, 'verstuurd');
        $row = $this->row($credit);
        self::assertSame('F-' . $this->year() . '-0102', $row['invoice_number']);
        self::assertNotEmpty($row['structured_reference']);
    }

    public function testOfferteVerbruiktGeenFactuurnummer(): void
    {
        // Expliciet: een offerte is geen factuur en krijgt ook bij
        // versturen geen factuurnummer/OGM; ze verbruikt dus geen
        // volgnummer uit de factuurreeks.
        $offerte = $this->insertConcept(['type' => 'offerte']);
        InvoiceService::issueInvoice($offerte, 'verstuurd');
        $row = $this->row($offerte);
        self::assertSame('CONCEPT-' . $offerte, $row['invoice_number']);
        self::assertEmpty($row['structured_reference']);

        $factuur = $this->insertConcept();
        InvoiceService::issueInvoice($factuur, 'open');
        self::assertSame(
            'F-' . $this->year() . '-0001',
            $this->row($factuur)['invoice_number']
        );
    }

    public function testLegacyGenummerdConceptBehoudtNummer(): void
    {
        // Concept van vóór de fix mét definitief nummer: niet
        // hernummeren (kan al gedeeld zijn), en de reeks telt het
        // nummer mee zodat er geen duplicaat ontstaat.
        $legacy = $this->insertConcept([
            'invoice_number' => 'F-' . $this->year() . '-0042',
            'structured_reference' => BelgianInvoice::structuredReference(42),
        ]);
        InvoiceService::issueInvoice($legacy, 'open');
        self::assertSame(
            'F-' . $this->year() . '-0042',
            $this->row($legacy)['invoice_number']
        );
        $volgende = $this->insertConcept();
        InvoiceService::issueInvoice($volgende, 'open');
        self::assertSame(
            'F-' . $this->year() . '-0043',
            $this->row($volgende)['invoice_number']
        );
    }

    public function testReeksGrenzenJaarEnVijfCijfers(): void
    {
        // Alleen een vorig jaar in de reeks: dit jaar start op 0001.
        $vorigJaar = (string) ((int) $this->year() - 1);
        $this->insertInvoice([
            'invoice_number' => 'F-' . $vorigJaar . '-9999',
            'payment_status' => 'betaald',
        ]);
        $eerste = $this->insertConcept();
        InvoiceService::issueInvoice($eerste, 'open');
        self::assertSame(
            'F-' . $this->year() . '-0001',
            $this->row($eerste)['invoice_number']
        );

        // Grens 9999 -> 10000 (padding groeit mee, geen truncatie).
        Database::execute(
            "UPDATE company_settings SET invoice_prefix = 'X-' WHERE id = 1"
        );
        $this->insertInvoice([
            'invoice_number' => 'X-' . $this->year() . '-9999',
            'payment_status' => 'betaald',
        ]);
        $groot = $this->insertConcept();
        InvoiceService::issueInvoice($groot, 'open');
        self::assertSame(
            'X-' . $this->year() . '-10000',
            $this->row($groot)['invoice_number']
        );
    }

    public function testNumberingCheckPerReeksEnNegeertConcepten(): void
    {
        // Prefixwissel (seed F-, instellingen FACT-): gaten in de
        // tweede reeks mogen niet onzichtbaar blijven, en
        // concept-aanduidingen tellen nooit mee.
        $check = BelgianInvoice::numberingCheck([
            'F-' . $this->year() . '-0101',
            'F-' . $this->year() . '-0102',
            'FACT-' . $this->year() . '-0175',
            'FACT-' . $this->year() . '-0177',
            'CONCEPT-5',
            'CONCEPT-9',
        ]);
        self::assertSame([176], $check['gaps']);
        self::assertSame([], $check['duplicates']);
    }

    // ── Aanmaak-/verwijderpaden (broncode; live op MariaDB) ───────

    public function testAanmaakpadenKennenGeenDefinitiefNummerToe(): void
    {
        $controller = $this->repoFile('src/Controllers/InvoiceController.php');
        self::assertStringNotContainsString(
            'CompanySettings::invoiceNumber($id)',
            $controller,
            'store mag geen definitief nummer bij aanmaak toekennen'
        );
        self::assertStringNotContainsString(
            'CompanySettings::invoiceNumber($creditId)',
            $controller,
            'creditnota mag geen definitief nummer bij aanmaak toekennen'
        );
        self::assertStringContainsString('conceptNumber', $controller);

        $service = $this->repoFile('src/Services/InvoiceService.php');
        $create = substr($service, (int) strpos($service, 'function createFromWorkOrder'));
        $create = substr($create, 0, (int) strpos($create, 'function prepareIssue'));
        self::assertStringContainsString('conceptNumber', $create);
        self::assertStringNotContainsString('invoiceNumber($invoiceId)', $create);
        self::assertStringNotContainsString(
            'structuredReference($invoiceId)',
            $create,
            'createFromWorkOrder mag geen OGM bij aanmaak toekennen'
        );

        $automation = $this->repoFile('src/Services/AutomationService.php');
        self::assertStringNotContainsString(
            'CompanySettings::invoiceNumber($invId)',
            $automation,
            'contract-auto-factuur mag geen definitief nummer bij aanmaak toekennen'
        );
        self::assertStringContainsString('conceptNumber', $automation);
    }

    public function testDestroyWeigertGenummerdConceptEnArchiefSluitPlaceholderUit(): void
    {
        $controller = $this->repoFile('src/Controllers/InvoiceController.php');
        $destroy = substr($controller, (int) strpos($controller, 'function destroy'));
        $destroy = substr($destroy, 0, (int) strpos($destroy, 'function recalculateTotals'));
        self::assertStringContainsString(
            'isConceptNumber',
            $destroy,
            'een concept mét definitief nummer mag niet verwijderd worden (gat)'
        );
        self::assertStringContainsString('annuleer', $destroy);

        $archive = substr($controller, (int) strpos($controller, 'function archiveExport'));
        $archive = substr($archive, 0, (int) strpos($archive, 'function creditCapExceeded'));
        self::assertStringContainsString(
            'CONCEPT-',
            $archive,
            'archief/nummeringscontrole mag placeholders niet meetellen'
        );
    }
}
