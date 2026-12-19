<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Services\JobQueue;
use GaragePro\Services\SepayService;
use PHPUnit\Framework\TestCase;

/**
 * HARDCORE batch 5: races/claims/jobs/sepay.
 */
final class HardcoreRaceTest extends TestCase
{
    private function source(string $rel): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $rel);
    }

    public function testJobClassAllowlist(): void
    {
        self::assertTrue(JobQueue::isAllowedJobClass(\GaragePro\Jobs\SendEmailJob::class));
        self::assertFalse(JobQueue::isAllowedJobClass('GaragePro\\Services\\SepayService'));
        self::assertFalse(JobQueue::isAllowedJobClass('stdClass'));
        $src = $this->source('src/Services/JobQueue.php');
        self::assertStringContainsString('isAllowedJobClass((string) $jobClass)', $src);
        self::assertStringContainsString('reclaimStuck', $src);
    }

    public function testJobPayloadRedactie(): void
    {
        $redacted = JobQueue::redactPayload(json_encode([
            'to' => 'klant@example.be',
            'html' => '<p>geheim</p>',
            'api_token' => 'abc',
            'invoice_id' => 7,
        ]));
        self::assertSame('***', $redacted['html']);
        self::assertSame('***', $redacted['api_token']);
        self::assertSame(7, $redacted['invoice_id']);
    }

    public function testSepayBedragBindingEnFailClosed(): void
    {
        self::assertTrue(SepayService::amountMatches(121.00, '121.00'));
        self::assertFalse(SepayService::amountMatches(121.00, '1.00'));
        self::assertFalse(SepayService::amountMatches(121.00, null));
        $src = $this->source('src/Services/SepayService.php');
        self::assertStringNotContainsString('log and continue', $src);
        // GP-040: Sepay boekt betaald + kasboek via PaymentBookingService.
        self::assertStringContainsString('PaymentBookingService::bookPaidRemaining', $src);
    }

    public function testSendingClaimsEnLocks(): void
    {
        self::assertStringContainsString(
            "peppol_status = 'sending'",
            $this->source('src/Services/PeppolService.php')
        );
        self::assertStringContainsString(
            "status = 'sending'",
            $this->source('src/Services/CarPassService.php')
        );
        self::assertStringContainsString(
            'FOR UPDATE',
            $this->source('src/Controllers/WorkorderLineController.php')
        );
        self::assertStringContainsString(
            'FROM order_items WHERE order_id = ? FOR UPDATE',
            $this->source('src/Services/OrderService.php')
        );
        self::assertStringContainsString(
            'AND is_reconciled = 1',
            $this->source('src/Services/CodaService.php')
        );
        $register = $this->source('src/Controllers/GarageRegisterController.php');
        self::assertStringContainsString("unset(\$data['is_locked'])", $register);
        self::assertStringContainsString('AND is_locked = 0', $register);
    }
}
