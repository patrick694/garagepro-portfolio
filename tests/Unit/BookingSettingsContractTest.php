<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Controllers\SettingsController;
use GaragePro\Services\CompanySettings;
use GaragePro\Services\OnlineBookingService;
use PHPUnit\Framework\TestCase;

/**
 * Contract voor de booking-instellingen-UI (GET/PUT /settings).
 * Gaten die dit bewaakt:
 * - booking-keys ontbraken in de defaults, dus een lege
 *   company_settings gaf ze niet terug aan de UI;
 * - booking_enabled als JSON-boolean werd geweigerd, floats als
 *   1.5/60.9 werden stil afgekapt;
 * - opening >= sluiting werd opgeslagen en daarna stil door de
 *   service gereset naar 08:00-17:00;
 * - slot/capaciteit buiten [30..120]/20 werden opgeslagen maar
 *   door OnlineBookingService genegeerd;
 * - validatiefouten hadden lege details (UI kon geen veld markeren).
 */
class BookingSettingsContractTest extends TestCase
{
    /** @return array<string, mixed> */
    private function current(): array
    {
        return SettingsController::normalizePayload([]);
    }

    public function testDefaultsContainBookingKeys(): void
    {
        $defaults = CompanySettings::defaults();
        self::assertSame(1, $defaults['booking_enabled']);
        self::assertSame('08:00', $defaults['booking_open_time']);
        self::assertSame('17:00', $defaults['booking_close_time']);
        self::assertSame(60, $defaults['booking_slot_minutes']);
        self::assertSame(2, $defaults['booking_capacity_per_slot']);
    }

    public function testNormalizeEmptyRowGivesTypedDefaults(): void
    {
        $data = $this->current();
        self::assertSame(1, $data['booking_enabled']);
        self::assertSame('08:00', $data['booking_open_time']);
        self::assertSame('17:00', $data['booking_close_time']);
        self::assertSame(60, $data['booking_slot_minutes']);
        self::assertSame(2, $data['booking_capacity_per_slot']);
        self::assertSame(21, $data['default_vat_rate']);
        self::assertSame(60.0, $data['labor_rate']);
    }

    public function testNormalizeCastsDbStringsAndNulls(): void
    {
        $data = SettingsController::normalizePayload([
            'booking_enabled' => '0',
            'booking_open_time' => '09:30:00',
            'booking_slot_minutes' => '45',
            'booking_capacity_per_slot' => null,
            'geheim' => 'mag niet terugkomen',
        ]);
        self::assertSame(0, $data['booking_enabled']);
        self::assertSame('09:30', $data['booking_open_time']);
        self::assertSame(45, $data['booking_slot_minutes']);
        self::assertSame(2, $data['booking_capacity_per_slot']);
        self::assertArrayNotHasKey('geheim', $data);
    }

    public function testEnabledAcceptsBoolIntAndString(): void
    {
        $cases = [[true, 1], [false, 0], [1, 1], [0, 0], ['1', 1], ['0', 0]];
        foreach ($cases as [$in, $out]) {
            $result = SettingsController::validatePayload(
                ['booking_enabled' => $in],
                $this->current()
            );
            self::assertSame([], $result['errors'], var_export($in, true));
            self::assertSame($out, $result['values']['booking_enabled']);
        }
        foreach ([2, 1.5, 'ja', null] as $in) {
            $result = SettingsController::validatePayload(
                ['booking_enabled' => $in],
                $this->current()
            );
            self::assertArrayHasKey('booking_enabled', $result['errors']);
        }
    }

    public function testSlotAndCapacityRangesAndTypes(): void
    {
        $ok = SettingsController::validatePayload(
            ['booking_slot_minutes' => 15, 'booking_capacity_per_slot' => 50],
            $this->current()
        );
        self::assertSame([], $ok['errors']);
        self::assertSame(15, $ok['values']['booking_slot_minutes']);
        self::assertSame(50, $ok['values']['booking_capacity_per_slot']);

        $invalid = [
            ['booking_slot_minutes' => 14],
            ['booking_slot_minutes' => 481],
            ['booking_slot_minutes' => 60.9],
            ['booking_slot_minutes' => 'abc'],
            ['booking_slot_minutes' => true],
            ['booking_capacity_per_slot' => 0],
            ['booking_capacity_per_slot' => 51],
            ['booking_capacity_per_slot' => 2.5],
        ];
        foreach ($invalid as $body) {
            $result = SettingsController::validatePayload($body, $this->current());
            self::assertNotSame([], $result['errors'], json_encode($body) ?: '');
        }
    }

    public function testServiceHonoursStoredSlotAndCapacity(): void
    {
        $settings = OnlineBookingService::settings([
            'booking_enabled' => 1,
            'booking_open_time' => '08:00',
            'booking_close_time' => '17:00',
            'booking_slot_minutes' => 15,
            'booking_capacity_per_slot' => 50,
        ]);
        self::assertSame(15, $settings['slot_minutes']);
        self::assertSame(50, $settings['capacity']);
        $settings = OnlineBookingService::settings([
            'booking_slot_minutes' => 240,
            'booking_capacity_per_slot' => 30,
        ]);
        self::assertSame(240, $settings['slot_minutes']);
        self::assertSame(30, $settings['capacity']);
    }

    public function testOpenMustBeBeforeClose(): void
    {
        $result = SettingsController::validatePayload(
            ['booking_open_time' => '17:00', 'booking_close_time' => '08:00'],
            $this->current()
        );
        self::assertArrayHasKey('booking_open_time', $result['errors']);
        self::assertArrayHasKey('booking_close_time', $result['errors']);

        // Alleen openingstijd wijzigen, t.o.v. opgeslagen sluiting.
        $result = SettingsController::validatePayload(
            ['booking_open_time' => '18:00'],
            $this->current()
        );
        self::assertArrayHasKey('booking_open_time', $result['errors']);
    }

    public function testSlotMustFitWindow(): void
    {
        $result = SettingsController::validatePayload(
            [
                'booking_open_time' => '16:00',
                'booking_close_time' => '17:00',
                'booking_slot_minutes' => 120,
            ],
            $this->current()
        );
        self::assertArrayHasKey('booking_slot_minutes', $result['errors']);
    }

    public function testTimesNormalizedAndValidated(): void
    {
        $result = SettingsController::validatePayload(
            ['booking_open_time' => '09:30:00'],
            $this->current()
        );
        self::assertSame([], $result['errors']);
        self::assertSame('09:30', $result['values']['booking_open_time']);

        foreach (['24:00', '9:30', '08:60', 830, null] as $in) {
            $result = SettingsController::validatePayload(
                ['booking_open_time' => $in],
                $this->current()
            );
            self::assertArrayHasKey('booking_open_time', $result['errors']);
        }
    }

    public function testAllFieldErrorsCollectedWithDutchMessages(): void
    {
        $result = SettingsController::validatePayload(
            [
                'booking_enabled' => 7,
                'booking_slot_minutes' => 5,
                'email' => 'geen-email',
                'onbekend' => 1,
            ],
            $this->current()
        );
        self::assertSame(
            ['booking_enabled', 'booking_slot_minutes', 'email', 'onbekend'],
            array_keys($result['errors'])
        );
        foreach ($result['errors'] as $message) {
            self::assertNotSame('', $message);
        }
    }

    public function testStringLengthFollowsColumnLimits(): void
    {
        $result = SettingsController::validatePayload(
            ['postal_code' => str_repeat('1', 21)],
            $this->current()
        );
        self::assertArrayHasKey('postal_code', $result['errors']);
        $result = SettingsController::validatePayload(
            ['company_name' => str_repeat('a', 255)],
            $this->current()
        );
        self::assertSame([], $result['errors']);
    }
}
