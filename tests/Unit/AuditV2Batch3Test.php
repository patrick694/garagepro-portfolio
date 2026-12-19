<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Services\CodaService;
use PHPUnit\Framework\TestCase;

class AuditV2Batch3Test extends TestCase
{
    // P1-7: status herberekenen uit som, ook omlaag
    public function testCodaStatusFullPayment(): void
    {
        self::assertSame('betaald', CodaService::computePaymentStatus(121.0, 121.0, 'verstuurd', '2026-12-01', '2026-12-31'));
        self::assertSame('betaald', CodaService::computePaymentStatus(121.0, 120.995, 'open', null, null));
    }

    public function testCodaStatusPartialPayment(): void
    {
        self::assertSame('deels_betaald', CodaService::computePaymentStatus(121.0, 50.0, 'verstuurd', '2026-12-01', '2026-12-31'));
        // Terug van betaald naar deels na unreconcile van één betaling
        self::assertSame('deels_betaald', CodaService::computePaymentStatus(121.0, 50.0, 'betaald', '2026-12-01', '2026-12-31'));
    }

    public function testCodaStatusUnreconcileRevertsToSentOrOpen(): void
    {
        self::assertSame(
            'verstuurd',
            CodaService::computePaymentStatus(121.0, 0.0, 'betaald', '2026-12-01', '2026-12-31', '2026-12-18')
        );
        self::assertSame(
            'open',
            CodaService::computePaymentStatus(121.0, 0.0, 'deels_betaald', null, '2026-12-31', '2026-12-18')
        );
        self::assertSame(
            'vervallen',
            CodaService::computePaymentStatus(121.0, 0.0, 'betaald', '2026-11-01', '2026-12-01', '2026-12-18')
        );
    }

    public function testCodaStatusUnpaidUnchangedAndCancelledUntouched(): void
    {
        self::assertSame('concept', CodaService::computePaymentStatus(121.0, 0.0, 'concept', null, null));
        self::assertSame('verstuurd', CodaService::computePaymentStatus(121.0, 0.0, 'verstuurd', '2026-12-01', null));
        self::assertSame('geannuleerd', CodaService::computePaymentStatus(121.0, 121.0, 'geannuleerd', null, null));
        // Nul-factuur wordt niet spontaan betaald zonder betaling
        self::assertSame('open', CodaService::computePaymentStatus(0.0, 0.0, 'open', null, null));
    }

    // P1-5/P1-7: bron-asserties voor DB-guards
    public function testInvoiceCancelDeleteReleasesWorkorder(): void
    {
        $code = (string) file_get_contents(dirname(__DIR__, 2) . '/src/Controllers/InvoiceController.php');
        // annuleren + verwijderen releasen, handmatige create markeert
        self::assertSame(2, substr_count($code, 'releaseWorkorderIfNoActiveInvoice'));
        self::assertSame(1, substr_count($code, 'markWorkorderInvoiced'));
        $svc = (string) file_get_contents(dirname(__DIR__, 2) . '/src/Services/InvoiceService.php');
        self::assertStringContainsString("status = 'COMPLETED'", $svc);
        // GP-037/038: NULL-status telt als actief, alleen facturen releasen
        self::assertStringContainsString(
            "COALESCE(payment_status, 'concept') <> 'geannuleerd'",
            $svc
        );
    }

    public function testInvoicedOnlyViaInvoiceService(): void
    {
        $code = (string) file_get_contents(
            dirname(__DIR__, 2) . '/src/Services/WorkorderStatusService.php'
        );
        self::assertStringContainsString("if (\$toStatus === 'INVOICED')", $code);
        self::assertStringContainsString("\$s['status_code'] !== 'INVOICED'", $code);
    }

    public function testCodaRematchUnreconcilesFirst(): void
    {
        $code = (string) file_get_contents(dirname(__DIR__, 2) . '/src/Services/CodaService.php');
        self::assertStringContainsString('recalculateInvoicePaymentStatus', $code);
        self::assertStringNotContainsString('updateInvoicePaymentStatus', $code);
        // manualMatch ontboekt bij rematch, unmatch/deleteFile in transactie
        self::assertMatchesRegularExpression(
            '/function manualMatch.*?unreconcileTransaction.*?setMatch/s',
            $code
        );
        // GP-040: status/paid_date-herberekening in PaymentBookingService.
        self::assertStringContainsString('PaymentBookingService::recalculate', $code);
        $booking = (string) file_get_contents(
            dirname(__DIR__, 2) . '/src/Services/PaymentBookingService.php'
        );
        self::assertStringContainsString('paid_date = ?', $booking);
    }
}
