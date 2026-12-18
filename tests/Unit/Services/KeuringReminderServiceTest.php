<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit\Services;

use GaragePro\Services\GmailService;
use GaragePro\Services\KeuringReminderService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * KeuringReminderServiceTest
 *
 * Alle tests draaien zonder DB of echte Gmail verbinding:
 *  - buildText() / buildHtml()  → Reflection + stub bedrijfsgegevens
 *  - processReminders()         → Anonieme subklasse die fetchDueVehicles()
 *                                 overschrijft + GmailService Mock
 */
#[AllowMockObjectsWithoutExpectations]
class KeuringReminderServiceTest extends TestCase
{
    private KeuringReminderService $service;

    /** @var ReflectionClass<KeuringReminderService> */
    private ReflectionClass $reflection;

    /** @var MockObject&GmailService */
    private MockObject $gmailMock;

    /** Stub bedrijfsgegevens (vervangt DB-aanroep) */
    private array $stubBedrijf = [
        'naam'       => 'Garage Test BV',
        'rechtsvorm' => 'BV',
        'adres'      => 'Teststraat 1',
        'postcode'   => '2000',
        'stad'       => 'Antwerpen',
        'tel'        => '03 123 45 67',
        'email'      => 'info@garage.test',
        'btw'        => 'BE0123456789',
        'iban'       => 'BE68539007547034',
    ];

    /** Eén standaard test-voertuig */
    private array $stubVehicle = [
        'vehicle_id'          => 42,
        'license_plate'       => '1-ABC-234',
        'make'                => 'VW',
        'model'               => 'Golf',
        'keurings_datum'      => '2026-03-18',
        'customer_id'         => 99,
        'customer_name'       => 'Janssen',
        'customer_first_name' => 'Jan',
        'customer_email'      => 'jan@example.com',
    ];

    protected function setUp(): void
    {
        $this->gmailMock = $this->createMock(GmailService::class);

        $this->service    = new KeuringReminderService(1, $this->gmailMock);
        $this->reflection = new ReflectionClass($this->service);

        $bedrijfProp = $this->reflection->getProperty('bedrijf');
        $bedrijfProp->setValue($this->service, $this->stubBedrijf);
    }

    // =========================================================================
    // buildText()
    // =========================================================================

    private function callBuildText(string $klantNaam, string $voertuig, string $nummerplaat, string $datum, int $days): string
    {
        $method = $this->reflection->getMethod('buildText');
        return $method->invoke($this->service, $klantNaam, $voertuig, $nummerplaat, $datum, $days);
    }

    public function testBuildTextContainsKlantNaam(): void
    {
        $text = $this->callBuildText('Jan Janssen', 'VW Golf', '1-ABC-234', '2026-03-18', 28);
        $this->assertStringContainsString('Jan Janssen', $text);
    }

    public function testBuildTextContainsNummerplaat(): void
    {
        $text = $this->callBuildText('Jan Janssen', 'VW Golf', '1-ABC-234', '2026-03-18', 28);
        $this->assertStringContainsString('1-ABC-234', $text);
    }

    public function testBuildTextContainsKeuringsDatum(): void
    {
        $text = $this->callBuildText('Jan Janssen', 'VW Golf', '1-ABC-234', '2026-03-18', 28);
        $this->assertStringContainsString('2026-03-18', $text);
    }

    public function testBuildTextContainsBedrijfInfo(): void
    {
        $text = $this->callBuildText('Jan Janssen', 'VW Golf', '1-ABC-234', '2026-03-18', 28);
        $this->assertStringContainsString('Garage Test BV', $text);
        $this->assertStringContainsString('03 123 45 67', $text);
        $this->assertStringContainsString('info@garage.test', $text);
    }

    public function testBuildTextSingularDagLabel(): void
    {
        $text = $this->callBuildText('Jan Janssen', 'VW Golf', '1-ABC-234', '2026-03-18', 1);
        $this->assertStringContainsString('1 dag', $text);
        $this->assertStringNotContainsString('1 dagen', $text);
    }

    public function testBuildTextPluralDagenLabel(): void
    {
        $text = $this->callBuildText('Jan Janssen', 'VW Golf', '1-ABC-234', '2026-03-18', 14);
        $this->assertStringContainsString('14 dagen', $text);
    }

    // =========================================================================
    // buildHtml()
    // =========================================================================

    private function callBuildHtml(string $klantNaam, string $voertuig, string $nummerplaat, string $datum, int $days): string
    {
        $method = $this->reflection->getMethod('buildHtml');
        return $method->invoke($this->service, $klantNaam, $voertuig, $nummerplaat, $datum, $days);
    }

    public function testBuildHtmlIsValidHtml(): void
    {
        $html = $this->callBuildHtml('Jan Janssen', 'VW Golf', '1-ABC-234', '2026-03-18', 28);
        $this->assertStringContainsString('<!DOCTYPE html>', $html);
        $this->assertStringContainsString('</html>', $html);
        $this->assertStringContainsString('charset="UTF-8"', $html);
    }

    public function testBuildHtmlContainsKlantNaam(): void
    {
        $html = $this->callBuildHtml('Jan Janssen', 'VW Golf', '1-ABC-234', '2026-03-18', 28);
        $this->assertStringContainsString('Jan Janssen', $html);
    }

    public function testBuildHtmlContainsNummerplaat(): void
    {
        $html = $this->callBuildHtml('Jan Janssen', 'VW Golf', '1-ABC-234', '2026-03-18', 28);
        $this->assertStringContainsString('1-ABC-234', $html);
    }

    public function testBuildHtmlContainsBedrijfsnaam(): void
    {
        $html = $this->callBuildHtml('Jan Janssen', 'VW Golf', '1-ABC-234', '2026-03-18', 28);
        $this->assertStringContainsString('Garage Test BV', $html);
    }

    public function testBuildHtmlUrgentColorForLessThan14Days(): void
    {
        $html = $this->callBuildHtml('Jan Janssen', 'VW Golf', '1-ABC-234', '2026-03-18', 7);
        $this->assertStringContainsString('#EF4444', $html);
        $this->assertStringContainsString('Dringend!', $html);
    }

    public function testBuildHtmlWarningColorForMoreThan14Days(): void
    {
        $html = $this->callBuildHtml('Jan Janssen', 'VW Golf', '1-ABC-234', '2026-03-18', 20);
        $this->assertStringContainsString('#F59E0B', $html);
        $this->assertStringContainsString('Binnenkort', $html);
    }

    public function testBuildHtmlContainsDagenLabel(): void
    {
        $html28 = $this->callBuildHtml('Jan Janssen', 'VW Golf', '1-ABC-234', '2026-03-18', 28);
        $this->assertStringContainsString('28 dagen', $html28);

        $html1 = $this->callBuildHtml('Jan Janssen', 'VW Golf', '1-ABC-234', '2026-03-18', 1);
        $this->assertStringContainsString('1 dag', $html1);
    }

    // =========================================================================
    // processReminders() — met Mocks, geen DB vereist
    // =========================================================================

    /**
     * Anonieme subklasse die alle DB-methoden overschrijft.
     * processReminders() wordt volledig getest zonder databaseverbinding.
     */
    private function makeTestableService(
        array $vehicles,
        bool $reminderAlreadySent = false,
        bool $activeWorkorder = false
    ): KeuringReminderService {
        $gmailMock = $this->gmailMock;

        $service = new class (
            1,
            $gmailMock,
            $vehicles,
            $reminderAlreadySent,
            $activeWorkorder
        ) extends KeuringReminderService {
            public function __construct(
                int $gmailUserId,
                GmailService $gmail,
                private readonly array $stubbedVehicles,
                private readonly bool $stubbedAlreadySent,
                private readonly bool $stubbedActiveWorkorder
            ) {
                parent::__construct($gmailUserId, $gmail);
            }

            protected function fetchDueVehicles(): array
            {
                return $this->stubbedVehicles;
            }

            protected function hasReminderAlreadySent(int $vehicleId, string $keuringsDatum): bool
            {
                return $this->stubbedAlreadySent;
            }

            protected function hasActiveWorkorder(int $vehicleId): bool
            {
                return $this->stubbedActiveWorkorder;
            }

            // Noop DB-schrijfoperaties
            protected function logNotification(string $email, string $eventType, string $subject, string $body, string $refType, int $refId): int
            {
                return 0;
            }

            protected function updateStatus(int $logId, string $status, ?string $error): void
            {
                // noop — geen DB vereist
            }
        };

        // Injecteer stub bedrijfsgegevens
        $ref = new ReflectionClass($service);
        $parent = $ref->getParentClass();
        self::assertNotFalse($parent);
        $parent->getProperty('bedrijf')->setValue($service, $this->stubBedrijf);

        return $service;
    }

    public function testProcessRemindersReturnsCorrectStructure(): void
    {
        $service = $this->makeTestableService([]);
        $result  = $service->processReminders();

        $this->assertArrayHasKey('sent', $result);
        $this->assertArrayHasKey('skipped', $result);
        $this->assertArrayHasKey('errors', $result);
        $this->assertArrayHasKey('details', $result);
        $this->assertSame([], $result['details']);
    }

    public function testProcessRemindersReturnsZerosWhenNoVehicles(): void
    {
        $service = $this->makeTestableService([]);
        $result  = $service->processReminders();

        $this->assertSame(0, $result['sent']);
        $this->assertSame(0, $result['skipped']);
        $this->assertSame(0, $result['errors']);
        $this->assertEmpty($result['details']);
    }

    public function testProcessRemindersCallsGmailWhenVehicleFound(): void
    {
        $this->gmailMock
            ->expects($this->once())
            ->method('sendEmail')
            ->willReturn(['success' => true, 'gmail_message_id' => 'msg-123']);

        $service = $this->makeTestableService([$this->stubVehicle]);
        $result  = $service->processReminders();

        $this->assertSame(1, $result['sent']);
        $this->assertSame(0, $result['skipped']);
        $this->assertCount(1, $result['details']);
        $this->assertSame('jan@example.com', $result['details'][0]['to']);
    }

    public function testProcessRemindersSkipsWhenReminderAlreadySent(): void
    {
        $this->gmailMock->expects($this->never())->method('sendEmail');

        $service = $this->makeTestableService([$this->stubVehicle], reminderAlreadySent: true);
        $result  = $service->processReminders();

        $this->assertSame(0, $result['sent']);
        $this->assertSame(1, $result['skipped']);
    }

    public function testProcessRemindersSkipsWhenActiveWorkorderExists(): void
    {
        $this->gmailMock->expects($this->never())->method('sendEmail');

        $service = $this->makeTestableService([$this->stubVehicle], activeWorkorder: true);
        $result  = $service->processReminders();

        $this->assertSame(0, $result['sent']);
        $this->assertSame(1, $result['skipped']);
    }

    public function testProcessRemindersCountsErrorOnGmailFailure(): void
    {
        $this->gmailMock
            ->method('sendEmail')
            ->willReturn(['success' => false, 'error' => 'SMTP fout']);

        $service = $this->makeTestableService([$this->stubVehicle]);
        $result  = $service->processReminders();

        $this->assertSame(0, $result['sent']);
        $this->assertSame(1, $result['errors']);
    }

    public function testProcessRemindersHandlesMultipleVehicles(): void
    {
        $v2 = array_merge($this->stubVehicle, [
            'vehicle_id'     => 43,
            'license_plate'  => '2-XYZ-999',
            'customer_email' => 'piet@example.com',
        ]);

        $this->gmailMock
            ->expects($this->exactly(2))
            ->method('sendEmail')
            ->willReturn(['success' => true, 'gmail_message_id' => 'msg-456']);

        $service = $this->makeTestableService([$this->stubVehicle, $v2]);
        $result  = $service->processReminders();

        $this->assertSame(2, $result['sent']);
        $this->assertCount(2, $result['details']);
    }
}
