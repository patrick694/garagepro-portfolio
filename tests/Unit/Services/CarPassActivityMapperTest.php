<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit\Services;

use GaragePro\Services\CarPassActivityMapper;
use PHPUnit\Framework\TestCase;

class CarPassActivityMapperTest extends TestCase
{
    private CarPassActivityMapper $mapper;

    protected function setUp(): void
    {
        $this->mapper = new CarPassActivityMapper();
    }

    // ── map() ─────────────────────────────────────────────────────────

    public function testMapReturnsArrayWithRequiredKeys(): void
    {
        $result = $this->mapper->map('remmen vervangen');
        $this->assertIsArray($result);
        $this->assertNotEmpty($result);
        $this->assertArrayHasKey('code', $result[0]);
        $this->assertArrayHasKey('sub', $result[0]);
        $this->assertArrayHasKey('label', $result[0]);
        $this->assertArrayHasKey('score', $result[0]);
    }

    public function testMapRemmen(): void
    {
        $result = $this->mapper->map('Remmen vervangen');
        $codes = array_column($result, 'code');
        $this->assertContains('REPAIR_ADJUST', $codes);
    }

    public function testMapOnderhoud(): void
    {
        $result = $this->mapper->map('Grote onderhoudsbeurt uitvoeren');
        $codes = array_column($result, 'code');
        $this->assertContains('MAINTENANCE', $codes);
    }

    public function testMapBanden(): void
    {
        $result = $this->mapper->map('Winterbanden monteren');
        $codes = array_column($result, 'code');
        $this->assertContains('TYRES', $codes);
    }

    public function testMapCarrosserie(): void
    {
        $result = $this->mapper->map('Carrosserie herstellen na schade');
        $codes = array_column($result, 'code');
        $this->assertContains('BODYWORK', $codes);
    }

    public function testMapMotor(): void
    {
        $result = $this->mapper->map('Motor revisie uitvoeren');
        $codes = array_column($result, 'code');
        $this->assertContains('REPLACE_ASSEMBLE', $codes);
    }

    public function testMapKeuring(): void
    {
        $result = $this->mapper->map('Voertuig keuring voorbereiden');
        $codes = array_column($result, 'code');
        $this->assertContains('DIAGNOSTICS_REVIEW', $codes);
    }

    public function testMapMultipleKeywordsReturnsMultipleCodes(): void
    {
        $result = $this->mapper->map('Remmen en banden controleren plus olie verversen');
        $codes  = array_column($result, 'code');
        // Meerdere activiteiten verwacht
        $this->assertGreaterThan(1, count($result));
        $this->assertContains('REPAIR_ADJUST', $codes);
        $this->assertContains('TYRES', $codes);
        $this->assertContains('MAINTENANCE', $codes);
    }

    public function testMapCaseInsensitive(): void
    {
        $lower  = $this->mapper->map('remmen');
        $upper  = $this->mapper->map('REMMEN');
        $mixed  = $this->mapper->map('Remmen');
        $this->assertEquals(array_column($lower, 'code'), array_column($upper, 'code'));
        $this->assertEquals(array_column($lower, 'code'), array_column($mixed, 'code'));
    }

    public function testMapUnknownDescriptionReturnsDefault(): void
    {
        $result = $this->mapper->map('xyzqwerty onbekend123');
        $this->assertCount(1, $result);
        $this->assertSame('REPAIR_ADJUST', $result[0]['code']);
        $this->assertSame('OTHER', $result[0]['sub']);
        $this->assertSame(0, $result[0]['score']);
    }

    public function testMapEmptyStringReturnsDefault(): void
    {
        $result = $this->mapper->map('');
        $this->assertCount(1, $result);
        $this->assertSame('REPAIR_ADJUST', $result[0]['code']);
    }

    public function testMapResultSortedByScoreDesc(): void
    {
        $result = $this->mapper->map('remmen onderhoud banden');
        for ($i = 1; $i < count($result); $i++) {
            $this->assertGreaterThanOrEqual($result[$i]['score'], $result[$i - 1]['score']);
        }
    }

    public function testMapAcidentalWhitespace(): void
    {
        $result = $this->mapper->map('  remmen  ');
        $codes  = array_column($result, 'code');
        $this->assertContains('REPAIR_ADJUST', $codes);
    }

    // ── isValidCode() ─────────────────────────────────────────────────

    #[\PHPUnit\Framework\Attributes\DataProvider('validCodesProvider')]
    public function testIsValidCodeReturnsTrueForValidCodes(string $code): void
    {
        $this->assertTrue($this->mapper->isValidCode($code));
    }

    public static function validCodesProvider(): array
    {
        return [
            ['MAINTENANCE'],
            ['DIAGNOSTICS_REVIEW'],
            ['REPAIR_ADJUST'],
            ['REPLACE_ASSEMBLE'],
            ['BODYWORK'],
            ['TYRES'],
            ['ROADSIDE_ASSISTANCE'],
        ];
    }

    public function testIsValidCodeReturnsFalseForInvalidCode(): void
    {
        $this->assertFalse($this->mapper->isValidCode('INVALID_CODE'));
        $this->assertFalse($this->mapper->isValidCode(''));
        $this->assertFalse($this->mapper->isValidCode('maintenance'));  // lowercase
    }

    // ── getAllActivities() ────────────────────────────────────────────

    public function testGetAllActivitiesReturnsNonEmptyArray(): void
    {
        $activities = $this->mapper->getAllActivities();
        $this->assertNotEmpty($activities);
    }

    public function testGetAllActivitiesHaveRequiredKeys(): void
    {
        $activities = $this->mapper->getAllActivities();
        foreach ($activities as $activity) {
            $this->assertArrayHasKey('code', $activity);
            $this->assertArrayHasKey('sub', $activity);
            $this->assertArrayHasKey('label', $activity);
        }
    }

    public function testGetAllActivitiesAreUnique(): void
    {
        $activities = $this->mapper->getAllActivities();
        $keys       = array_map(fn($a) => $a['code'] . '|' . $a['sub'], $activities);
        $this->assertSame(count($keys), count(array_unique($keys)), 'Duplicate code|sub combinaties gevonden');
    }

    public function testGetAllActivitiesOnlyContainsValidCodes(): void
    {
        $activities = $this->mapper->getAllActivities();
        foreach ($activities as $activity) {
            $this->assertTrue(
                $this->mapper->isValidCode($activity['code']),
                "Ongeldige code gevonden: {$activity['code']}"
            );
        }
    }

    public function testGetAllActivitiesContainsExpectedMainCategories(): void
    {
        $activities = $this->mapper->getAllActivities();
        $codes      = array_unique(array_column($activities, 'code'));

        $this->assertContains('MAINTENANCE', $codes);
        $this->assertContains('REPAIR_ADJUST', $codes);
        $this->assertContains('BODYWORK', $codes);
        $this->assertContains('TYRES', $codes);
        $this->assertContains('REPLACE_ASSEMBLE', $codes);
        $this->assertContains('DIAGNOSTICS_REVIEW', $codes);
    }
}
