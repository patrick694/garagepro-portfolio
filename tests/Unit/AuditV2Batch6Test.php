<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Controllers\InvoiceController;
use GaragePro\Services\AutomationService;
use GaragePro\Services\CompanySettings;
use GaragePro\Validators\SupplierValidator;
use GaragePro\Validators\WorkorderLineValidator;
use PHPUnit\Framework\TestCase;

class AuditV2Batch6Test extends TestCase
{
    private function src(string $rel): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $rel);
    }

    public function testTotalsFromLinesPerLineRounding(): void
    {
        $totals = CompanySettings::totalsFromLines([
            ['quantity' => 2, 'unit_price' => 65.00, 'vat_percentage' => 21],
            ['quantity' => 0.5, 'unit_price' => 65.00, 'vat_percentage' => 21],
        ]);
        self::assertSame(162.50, $totals['subtotal']);
        self::assertSame(34.13, $totals['vat_amount']);
        self::assertSame(196.63, $totals['total']);
        self::assertSame(
            $totals,
            InvoiceController::computeManualTotals([
                ['quantity' => 2, 'unit_price' => 65.00, 'vat_percentage' => 21],
                ['quantity' => 0.5, 'unit_price' => 65.00, 'vat_percentage' => 21],
            ], 999.0, 999.0)
        );
        self::assertSame(
            ['subtotal' => 0.0, 'vat_amount' => 0.0, 'total' => 0.0],
            CompanySettings::totalsFromLines([])
        );
    }

    public function testSettingsDefaultsAndEmptyRow(): void
    {
        $defaults = CompanySettings::defaults();
        self::assertSame('F-', $defaults['invoice_prefix']);
        self::assertSame('WO-', $defaults['workorder_prefix']);
        self::assertSame(30, $defaults['payment_days']);
        $code = $this->src('src/Controllers/SettingsController.php');
        self::assertStringNotContainsString("notFound('Geen instellingen')", $code);
        self::assertStringContainsString('ON DUPLICATE KEY UPDATE', $code);
        self::assertStringContainsString('labor_rate', $code);
        self::assertStringContainsString(
            'INSERT IGNORE INTO company_settings',
            $this->src('database/docker_init.sql')
        );
    }

    public function testSettingsActuallyUsed(): void
    {
        self::assertStringContainsString(
            'CompanySettings::laborRate()',
            $this->src('src/Services/InvoiceService.php')
        );
        self::assertStringContainsString(
            'CompanySettings::paymentDays()',
            $this->src('src/Services/InvoiceService.php')
        );
        // GP-006: aanmaak geeft alleen een concept-aanduiding; het
        // definitieve nummer (prefix uit instellingen) wordt bij
        // uitgifte in InvoiceService toegekend.
        self::assertStringContainsString(
            'CompanySettings::conceptNumber($id)',
            $this->src('src/Controllers/InvoiceController.php')
        );
        self::assertStringContainsString(
            'CompanySettings::invoiceNumberPrefix()',
            $this->src('src/Services/InvoiceService.php')
        );
        self::assertStringContainsString(
            'CompanySettings::workorderNumberPrefix()',
            $this->src('src/Services/WorkorderService.php')
        );
        self::assertStringNotContainsString(
            "'unit_price' => 60.00",
            $this->src('src/Services/InvoiceService.php')
        );
    }

    public function testInvoiceTerminalFieldsAndCashbookAndSentDate(): void
    {
        $code = $this->src('src/Controllers/InvoiceController.php');
        self::assertStringContainsString("in_array(\$from, ['betaald', 'geannuleerd'], true)", $code);
        // GP-040: kasboekboeking via PaymentBookingService.
        self::assertStringContainsString('PaymentBookingService::bookPaidRemaining', $code);
        self::assertStringContainsString('zeroWhenEmpty', $code);
        // GP-039: sent_date wordt in issueInvoice gezet (COALESCE).
        self::assertStringContainsString(
            'COALESCE(sent_date, ?)',
            $this->src('src/Services/InvoiceService.php')
        );
    }

    public function testWorkorderCompletedDateApprovalAndGuards(): void
    {
        $status = $this->src('src/Services/WorkorderStatusService.php');
        self::assertStringContainsString('completed_date = CASE', $status);
        self::assertStringContainsString('pending_approval = ?', $status);
        self::assertStringContainsString("status = 'pending'", $status);
        $service = $this->src('src/Services/WorkorderService.php');
        self::assertStringContainsString(
            "unset(\$data['workorder_number'], \$data['completed_date'])",
            $service
        );
        self::assertStringContainsString('Klant kan alleen gewijzigd worden', $service);
    }

    public function testReceiveUnknownPartCodeIsErrorAndOrderedRelease(): void
    {
        $code = $this->src('src/Services/OrderService.php');
        self::assertStringContainsString('Onbekende part_code', $code);
        self::assertStringContainsString('Onbekend orderitem', $code);
        self::assertStringContainsString('releaseOrderedLines', $code);
        // GP-041: portable release (geen MySQL JOIN-UPDATE).
        self::assertStringContainsString('SET is_ordered = 0', $code);
    }

    public function testCodaMatcherGuards(): void
    {
        $code = $this->src('src/Services/CodaService.php');
        self::assertStringContainsString("type = 'factuur'", $code);
        self::assertStringContainsString('deels_betaald', $code);
        self::assertStringContainsString('[A-Z]{1,6}[-\\/]\\d{4}', $code);
        self::assertStringContainsString('Alleen inkomende betalingen', $code);
    }

    public function testContractPeriodFromStartDate(): void
    {
        self::assertSame(
            '2026-03-15',
            AutomationService::contractPeriodKey('2026-01-15', 'maandelijks', '2026-03-20')
        );
        self::assertSame(
            '2026-02-15',
            AutomationService::contractPeriodKey('2026-01-15', 'maandelijks', '2026-03-10')
        );
        self::assertSame(
            '2026-04-15',
            AutomationService::contractPeriodKey('2026-01-15', 'driemaandelijks', '2026-05-01')
        );
        self::assertSame(
            '2027-01-15',
            AutomationService::contractPeriodKey('2026-01-15', 'jaarlijks', '2027-02-01')
        );
        self::assertNull(
            AutomationService::contractPeriodKey('2026-01-15', 'maandelijks', '2026-01-01')
        );
        $code = $this->src('src/Services/AutomationService.php');
        self::assertStringContainsString('Claim + factuur in één transactie', $code);
        self::assertStringContainsString(
            "payment_status IN ('open', 'verstuurd', 'deels_betaald')",
            $code
        );
    }

    public function testPlanningOverlapWithoutTimes(): void
    {
        $code = $this->src('src/Controllers/PlanningController.php');
        self::assertStringContainsString('Zonder tijden = hele dag bezet', $code);
        self::assertStringContainsString('start_time IS NULL OR end_time IS NULL', $code);
    }

    public function testExternLineTypeAndSupplierTypeValidators(): void
    {
        $validator = new WorkorderLineValidator();
        self::assertTrue($validator->validate([
            'workorder_id' => 1,
            'description' => 'Extern werk',
            'type' => 'extern',
        ]));
        $supplier = new SupplierValidator();
        self::assertTrue($supplier->validate([
            'name' => 'Test BV',
            'email' => 'test@example.be',
            'type' => 'fabrikant',
        ]));
        $supplier2 = new SupplierValidator();
        self::assertFalse($supplier2->validate([
            'name' => 'Test BV',
            'email' => 'test@example.be',
            'type' => 'onbekend',
        ]));
    }

    public function testFrontendPayloadDropsFixed(): void
    {
        $overige = $this->src('frontend/js/modules/overige.js');
        self::assertStringContainsString('customer_name: document.getElementById', $overige);
        self::assertStringNotContainsString('fleet_name: document.getElementById', $overige);
        $inst = $this->src('frontend/js/modules/instellingen.js');
        self::assertStringContainsString('isp-bruggen', $inst);
        self::assertStringContainsString('isp-uurtarief', $inst);
        self::assertStringContainsString('connectGoogle', $inst);
        self::assertStringNotContainsString('href="${API}/google/auth"', $inst);
    }

    public function testFrontendStopwatchRetryAndFetchAllAndDetails(): void
    {
        $tijd = $this->src('frontend/js/modules/tijdregistratie.js');
        self::assertStringContainsString('Niet muteren vóór het opslaan', $tijd);
        $api = $this->src('frontend/js/api.js');
        self::assertStringContainsString('extractItems', $api);
        self::assertStringContainsString('error?.details', $api);
        $app = $this->src('frontend/js/app.js');
        self::assertStringContainsString('refreshData', $app);
        $stats = $this->src('frontend/js/modules/statistieken.js');
        self::assertStringContainsString('stat-tables', $stats);
    }

    public function testRouteShadowingAndStrictFieldsAndWebhookHonest(): void
    {
        $routes = $this->src('routes/workorders.php');
        self::assertLessThan(
            strpos($routes, "workorder-costs/{id}'"),
            strpos($routes, 'workorder-costs/summary')
        );
        self::assertStringContainsString(
            'rejectUnknownFields',
            $this->src('src/Controllers/ResourceController.php')
        );
        // Strict unknown-fields staat nu standaard aan in ResourceController.
        self::assertStringContainsString(
            'protected bool $strictFields = true;',
            $this->src('src/Controllers/ResourceController.php')
        );
        $webhook = $this->src('src/Controllers/WebhookController.php');
        self::assertStringContainsString('NOT_IMPLEMENTED', $webhook);
        self::assertStringNotContainsString("success(['message' => 'Order status updated'])", $webhook);
        self::assertFileDoesNotExist(
            dirname(__DIR__, 2) . '/src/Services/QuotePortalService.php'
        );
    }

    public function testPortalOpenAmountAndSeedConsistency(): void
    {
        self::assertStringContainsString(
            '"open","verstuurd","deels_betaald","vervallen"',
            $this->src('src/Controllers/CustomerPortalController.php')
        );
        $seed = $this->src('database/docker_init.sql');
        self::assertStringContainsString('162.50, 34.13, 196.63', $seed);
        self::assertStringContainsString('244.90, 51.43, 296.33', $seed);
        self::assertStringContainsString("'CON-2026-0102', 105,", $seed);
        self::assertStringContainsString('assigned_to, monteur_name', $seed);
        self::assertStringContainsString('uq_customers_customer_number', $seed);
    }

    public function testNumberingServerSideWithRetry(): void
    {
        self::assertStringContainsString(
            'TMP-',
            $this->src('src/Controllers/ContractController.php')
        );
        self::assertStringContainsString(
            'retry bij een race',
            $this->src('src/Controllers/CustomerController.php')
        );
        self::assertStringContainsString(
            'unset($data[\'supplier_number\'])',
            $this->src('src/Services/SupplierService.php')
        );
    }
}
