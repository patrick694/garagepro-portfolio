<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit\Services;

use GaragePro\Services\WorkorderStatusService;
use PHPUnit\Framework\TestCase;

/**
 * Statusguards die zonder DB beslissen: INVOICED mag nooit handmatig
 * gezet worden (alleen via een echte factuur), anders klopt de
 * invariant 'gefactureerd = actieve factuur bestaat' niet meer.
 */
class WorkorderStatusGuardTest extends TestCase
{
    public function testInvoicedOnlyViaInvoiceService(): void
    {
        $service = new WorkorderStatusService();
        foreach (['OPEN', 'IN_PROGRESS', 'COMPLETED', 'CANCELLED'] as $from) {
            $result = $service->validateTransition($from, 'INVOICED');
            self::assertFalse($result['valid'], $from);
            self::assertSame([], $result['allowed'] ?? null);
            self::assertStringContainsString('factuur', $result['message']);
        }
    }

    public function testSameStatusIsNoOp(): void
    {
        $service = new WorkorderStatusService();
        $result = $service->validateTransition('IN_PROGRESS', 'IN_PROGRESS');
        self::assertTrue($result['valid']);
    }
}
