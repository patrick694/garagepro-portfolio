<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit\Validators;

use GaragePro\Validators\CashbookValidator;
use GaragePro\Validators\InvoiceValidator;
use GaragePro\Validators\WorkorderValidator;
use PHPUnit\Framework\TestCase;

/**
 * Validators op de geldpaden (factuur, kasboek, werkorder) die eerder
 * geen eigen tests hadden: negatieve bedragen, datums en statussen
 * moeten aan de deur geweigerd worden.
 */
class InvoiceCashbookWorkorderValidatorTest extends TestCase
{
    public function testInvoiceValidator(): void
    {
        $v = new InvoiceValidator();
        self::assertTrue($v->validate([
            'customer_id' => 1,
            'type' => 'factuur',
            'subtotal' => 100.0,
            'vat_amount' => 21.0,
            'total' => 121.0,
            'payment_status' => 'open',
            'issue_date' => '2026-01-05',
            'due_date' => '2026-02-04',
        ]));

        self::assertFalse($v->validate(['type' => 'factuur'])); // klant verplicht
        self::assertFalse($v->validate(['customer_id' => 0]));
        self::assertFalse($v->validate(['customer_id' => 1, 'type' => 'bonnetje']));
        self::assertFalse($v->validate(['customer_id' => 1, 'total' => -1]));
        self::assertFalse($v->validate(['customer_id' => 1, 'vat_amount' => -21]));
        self::assertFalse($v->validate(['customer_id' => 1, 'payment_status' => 'misschien']));
        self::assertFalse($v->validate([
            'customer_id' => 1,
            'issue_date' => '2026-02-04',
            'due_date' => '2026-01-05',
        ]));
        self::assertArrayHasKey('due_date', $v->getErrors());

        // Update: deelvelden volstaan, maar dezelfde grenzen gelden.
        self::assertTrue($v->validateUpdate(['payment_status' => 'betaald']));
        self::assertFalse($v->validateUpdate(['payment_status' => 'misschien']));
        self::assertFalse($v->validateUpdate(['total' => -5]));
    }

    public function testCashbookValidatorAndImmutability(): void
    {
        $v = new CashbookValidator();
        self::assertTrue($v->validate([
            'date' => '2026-01-05',
            'type' => 'in',
            'amount' => 121.0,
            'description' => 'Factuur F-2026-0101 betaald',
        ]));
        self::assertFalse($v->validate([
            'date' => '2026-01-05', 'type' => 'in', 'amount' => 0,
            'description' => 'Nulboeking',
        ]));
        self::assertFalse($v->validate([
            'date' => '2026-01-05', 'type' => 'zijwaarts', 'amount' => 10,
            'description' => 'Verkeerd type',
        ]));
        self::assertFalse($v->validate([
            'date' => '2026-01-05', 'type' => 'uit', 'amount' => 10,
        ])); // omschrijving verplicht

        // Kasboekregels zijn immutable: update altijd geweigerd.
        self::assertFalse($v->validateUpdate(['amount' => 999]));
        self::assertArrayHasKey('_general', $v->getErrors());
    }

    public function testWorkorderValidatorUpdateGuards(): void
    {
        $v = new WorkorderValidator(false);
        self::assertTrue($v->validateUpdate([
            'description' => 'Remmen vervangen',
            'priority' => 'HIGH',
            'estimated_hours' => 2.5,
            'km_in' => 100000,
            'km_out' => 100010,
            'planned_date' => '2026-01-06',
        ]));

        // Kilometerstand kan niet dalen tijdens het werk.
        self::assertFalse($v->validateUpdate(['km_in' => 100010, 'km_out' => 100000]));
        self::assertArrayHasKey('km_out', $v->getErrors());
        self::assertFalse($v->validateUpdate(['estimated_hours' => -1]));
        self::assertFalse($v->validateUpdate(['estimated_cost' => -50]));
        self::assertFalse($v->validateUpdate(['priority' => 'ooit']));
        self::assertFalse($v->validateUpdate(['description' => 'x']));
        self::assertFalse($v->validateUpdate(['planned_date' => '06-01-2026']));
    }
}
