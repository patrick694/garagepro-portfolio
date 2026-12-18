<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit\Validators;

use GaragePro\Validators\TimeEntryValidator;
use PHPUnit\Framework\TestCase;

/**
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\GaragePro\Validators\TimeEntryValidator::class)]
class TimeEntryValidatorTest extends TestCase
{
    public function testValidNewEntry(): void
    {
        $v = new TimeEntryValidator(true);
        $result = $v->validate([
            'employee_id' => 1,
            'date'        => date('Y-m-d'),
            'start_time'  => '08:00',
            'end_time'    => '17:00',
            'status'      => 'concept',
        ]);
        $this->assertTrue($result, implode(', ', $v->getErrorsFlat()));
    }

    public function testRequiredFieldsMissingForNew(): void
    {
        $v = new TimeEntryValidator(true);
        $v->validate([]);
        $errors = $v->getErrors();
        $this->assertArrayHasKey('employee_id', $errors);
        $this->assertArrayHasKey('date', $errors);
    }

    public function testInvalidTimeFormat(): void
    {
        $v = new TimeEntryValidator(false);
        $v->validate(['start_time' => '8:00']);   // geen leading zero
        $this->assertArrayHasKey('start_time', $v->getErrors());
    }

    public function testEndBeforeStart(): void
    {
        $v = new TimeEntryValidator(false);
        $v->validate([
            'start_time' => '17:00',
            'end_time'   => '08:00',
        ]);
        // Moet een fout geven op start_time of end_time
        $errors = $v->getErrors();
        $this->assertFalse(empty($errors), 'Eindtijd vóór begintijd moet een fout geven');
    }

    public function testBreakMinutesTooHigh(): void
    {
        $v = new TimeEntryValidator(false);
        $v->validate(['break_minutes' => 600]);
        $this->assertArrayHasKey('break_minutes', $v->getErrors());
    }

    public function testInvalidStatus(): void
    {
        $v = new TimeEntryValidator(false);
        $v->validate(['status' => 'onbekend']);
        $this->assertArrayHasKey('status', $v->getErrors());
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('validStatusProvider')]
    public function testValidStatuses(string $status): void
    {
        $v = new TimeEntryValidator(false);
        $result = $v->validate(['status' => $status]);
        $this->assertTrue($result, "Status '{$status}' moet geldig zijn");
    }

    public static function validStatusProvider(): array
    {
        return [['concept'], ['ingediend'], ['goedgekeurd'], ['afgekeurd']];
    }

    public function testInvalidDate(): void
    {
        $v = new TimeEntryValidator(false);
        $v->validate(['date' => '18-02-2026']);  // verkeerd formaat
        $this->assertArrayHasKey('date', $v->getErrors());
    }
}
