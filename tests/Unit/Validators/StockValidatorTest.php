<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit\Validators;

use GaragePro\Validators\StockValidator;
use PHPUnit\Framework\TestCase;

/**
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\GaragePro\Validators\StockValidator::class)]
class StockValidatorTest extends TestCase
{
    public function testValidNewItem(): void
    {
        $v = new StockValidator(true);
        $result = $v->validate([
            'part_name'      => 'Remblok voor',
            'part_code'      => 'RBV-001',
            'sell_price'     => 24.99,
            'vat_percentage' => 21,
        ]);
        $this->assertTrue($result, implode(', ', $v->getErrorsFlat()));
    }

    public function testRequiredFieldsMissingForNew(): void
    {
        $v = new StockValidator(true);
        $v->validate([]);
        $errors = $v->getErrors();
        $this->assertArrayHasKey('part_name', $errors);
        $this->assertArrayHasKey('part_code', $errors);
    }

    public function testNoRequiredFieldsForUpdate(): void
    {
        $v = new StockValidator(false);
        $result = $v->validate([]);
        $this->assertTrue($result);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidVatProvider')]
    public function testInvalidVat(float|int $vat): void
    {
        $v = new StockValidator(false);
        $v->validate(['vat_percentage' => $vat]);
        $this->assertArrayHasKey('vat_percentage', $v->getErrors(), "BTW {$vat}% moet ongeldig zijn");
    }

    public static function invalidVatProvider(): array
    {
        return [[5], [7], [25], [100]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('validVatProvider')]
    public function testValidVat(float|int $vat): void
    {
        $v = new StockValidator(false);
        $result = $v->validate(['vat_percentage' => $vat]);
        $this->assertTrue($result, "BTW {$vat}% moet geldig zijn");
    }

    public static function validVatProvider(): array
    {
        return [[0], [6], [12], [21]];
    }

    public function testNegativeSellPrice(): void
    {
        $v = new StockValidator(false);
        $v->validate(['sell_price' => -1]);
        $this->assertArrayHasKey('sell_price', $v->getErrors());
    }

    public function testNegativeQuantity(): void
    {
        $v = new StockValidator(false);
        $v->validate(['quantity_in_stock' => -5]);
        $this->assertArrayHasKey('quantity_in_stock', $v->getErrors());
    }
}
