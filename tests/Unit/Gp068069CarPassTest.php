<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Services\CarPassService;
use PHPUnit\Framework\TestCase;

/**
 * GP-068/GP-069 — Car-Pass auto-flow (werkbeschrijving + status) en
 * duplicaten/retry/race. Pure logica + broncontracten; het echte
 * gedrag (mock, geen netwerk) wordt end-to-end geverifieerd via de
 * API op de dev-stack en tools/simulate_workflow.py.
 * GP-008 blijft BLOCKED: geen claim over live productie.
 */
class Gp068069CarPassTest extends TestCase
{
    private function source(string $path): string
    {
        $full = dirname(__DIR__, 2) . '/' . $path;
        self::assertFileExists($full);
        return (string) file_get_contents($full);
    }

    /** @return array<string, mixed> */
    private function settings(): array
    {
        return [
            'is_active' => 1,
            'mock_mode' => 1,
            'enterprise_number' => '0123456749',
            'entered_organisation' => '',
        ];
    }

    // ── GP-069: validatie werkbon-status / km-sanity / enterprise ──

    public function testSubmissionErrorWerkbonStatus(): void
    {
        foreach (['OPEN', 'IN_PROGRESS', 'WAITING_PARTS', 'WAITING_APPROVAL', 'CANCELLED'] as $status) {
            $error = CarPassService::submissionError(
                ['status' => $status, 'km_in' => 100000],
                100050,
                $this->settings()
            );
            self::assertNotNull($error, "status {$status} moet geweigerd worden");
            self::assertStringContainsString($status, (string) $error);
        }
        foreach (['COMPLETED', 'INVOICED'] as $status) {
            self::assertNull(CarPassService::submissionError(
                ['status' => $status, 'km_in' => 100000],
                100050,
                $this->settings()
            ));
        }
    }

    public function testSubmissionErrorKmSanity(): void
    {
        $wo = ['status' => 'COMPLETED', 'km_in' => 100000];
        self::assertNotNull(CarPassService::submissionError($wo, null, $this->settings()));
        self::assertNotNull(CarPassService::submissionError($wo, 0, $this->settings()));
        self::assertNotNull(CarPassService::submissionError($wo, -5, $this->settings()));
        // Km-uit lager dan km-in is inconsistent.
        self::assertNotNull(CarPassService::submissionError($wo, 99999, $this->settings()));
        // Absurd hoge stand (typefout met extra nul) wordt geweigerd.
        self::assertNotNull(CarPassService::submissionError(
            $wo,
            CarPassService::MAX_MILEAGE + 1,
            $this->settings()
        ));
        self::assertNull(CarPassService::submissionError($wo, 100000, $this->settings()));
    }

    public function testSubmissionErrorEnterprise(): void
    {
        $wo = ['status' => 'COMPLETED', 'km_in' => 100000];
        foreach (['', '123', 'abcdefghij', '2123456749'] as $bad) {
            $settings = $this->settings();
            $settings['enterprise_number'] = $bad;
            $error = CarPassService::submissionError($wo, 100050, $settings);
            self::assertNotNull($error, "enterprise '{$bad}' moet geweigerd worden");
            self::assertStringContainsString('ondernemingsnummer', (string) $error);
        }
        // BE-prefix wordt genormaliseerd geaccepteerd.
        $settings = $this->settings();
        $settings['enterprise_number'] = 'BE0123456749';
        self::assertNull(CarPassService::submissionError($wo, 100050, $settings));
        // Ongeldige entered_organisation wordt ook geweigerd.
        $settings = $this->settings();
        $settings['entered_organisation'] = 'niet-een-nummer';
        self::assertNotNull(CarPassService::submissionError($wo, 100050, $settings));
        $settings['entered_organisation'] = '0987654394';
        self::assertNull(CarPassService::submissionError($wo, 100050, $settings));
    }

    // ── GP-068: werkbeschrijving expliciet vs fallback werkbon+lijnen ──

    public function testBuildWorkDescriptionExplicietWint(): void
    {
        self::assertSame(
            'Remmen vervangen',
            CarPassService::buildWorkDescription(
                '  Remmen vervangen  ',
                'Werkbontekst',
                ['Lijn 1', 'Lijn 2']
            )
        );
    }

    public function testBuildWorkDescriptionFallbackWerkbonEnLijnen(): void
    {
        self::assertSame(
            'Periodiek onderhoud; Oliefilter vervangen; Remblokken vervangen',
            CarPassService::buildWorkDescription(
                null,
                'Periodiek onderhoud',
                ['Oliefilter vervangen', '', 'Remblokken vervangen']
            )
        );
        self::assertSame(
            'Alleen lijnen',
            CarPassService::buildWorkDescription('', '', ['Alleen lijnen'])
        );
        // Lege expliciete tekst valt terug, nooit een lege melding.
        self::assertNotSame(
            '',
            CarPassService::buildWorkDescription('   ', null, [])
        );
    }

    // ── GP-069: retry behoudt oorspronkelijke km/datum/beschrijving ──

    public function testResolveRetryDataBehoudtOrigineel(): void
    {
        $latest = [
            'odometer_reading' => 123456,
            'odometer_reading_date' => '2026-12-01',
            'work_description' => 'Remmen vervangen',
            'activities_json' => json_encode([
                ['code' => 'REPAIR_ADJUST', 'sub' => 'BRAKES', 'label' => 'Remmen', 'score' => 1],
            ]),
            'attempts' => 2,
        ];
        $resolved = CarPassService::resolveRetryData($latest, null, null);
        self::assertSame(123456, $resolved['mileage']);
        self::assertSame('2026-12-01', $resolved['odometer_reading_date']);
        self::assertSame('Remmen vervangen', $resolved['work_description']);
        self::assertSame('BRAKES', $resolved['activities'][0]['sub']);
    }

    public function testResolveRetryDataExplicieteCorrectieWintMaarDatumBlijft(): void
    {
        $latest = [
            'odometer_reading' => 123456,
            'odometer_reading_date' => '2026-12-01',
            'work_description' => 'Remmen vervangen',
            'activities_json' => '[]',
        ];
        $resolved = CarPassService::resolveRetryData($latest, 123460, 'Banden vervangen');
        self::assertSame(123460, $resolved['mileage']);
        // Datum blijft de oorspronkelijke afleesdatum, geen herberekening.
        self::assertSame('2026-12-01', $resolved['odometer_reading_date']);
        self::assertSame('Banden vervangen', $resolved['work_description']);
        self::assertSame('TYRES', $resolved['activities'][0]['code']);
    }

    // ── GP-068: mock simuleert beschrijving + status ──

    public function testMockStatusVoorEnNaBeschrijving(): void
    {
        $before = CarPassService::mockStatus(['description_sent' => 0]);
        self::assertTrue($before['descriptionToBeSent']);
        self::assertNotSame('PROCESSED', $before['status']);

        $after = CarPassService::mockStatus(['description_sent' => 1]);
        self::assertFalse($after['descriptionToBeSent']);
        self::assertSame('PROCESSED', $after['status']);
        self::assertSame('processed', $after['local_status']);
    }

    public function testAutoFlowStuurtBeschrijvingEnControleertStatus(): void
    {
        $src = $this->source('src/Services/CarPassService.php');
        // De verzendflow zelf (niet alleen losse endpoints) roept
        // statuscontrole + werkbeschrijving aan.
        self::assertStringContainsString('completeSubmission', $src);
        self::assertMatchesRegularExpression(
            '/function completeSubmission.*?checkStatus\(/s',
            $src
        );
        self::assertMatchesRegularExpression(
            '/function completeSubmission.*?submitDescription\(/s',
            $src
        );
        // Mock-status bestaat (geen echt HTTP-verkeer in mock-modus).
        self::assertMatchesRegularExpression(
            '/function checkStatus.*?mock_mode.*?mockStatus/s',
            $src
        );
        // Beschrijving opnieuw sturen is idempotent.
        self::assertMatchesRegularExpression(
            '/function submitDescription.*?description_sent.*?duplicate/s',
            $src
        );
    }

    // ── GP-069: één idempotent pad, unique + lock, geen nieuwe rij ──

    public function testActieveEnRetrybareStatussen(): void
    {
        foreach (['queued', 'sending', 'submitted', 'processed', 'confirmed'] as $status) {
            self::assertContains($status, CarPassService::ACTIVE_STATUSES);
        }
        foreach (['failed', 'error', 'issue', 'rejected'] as $status) {
            self::assertContains($status, CarPassService::RETRYABLE_STATUSES);
            self::assertNotContains($status, CarPassService::ACTIVE_STATUSES);
        }
    }

    public function testQueueRetrySubmitDelenIdempotentPad(): void
    {
        $src = $this->source('src/Services/CarPassService.php');
        // Queue/retry serialiseren op de werkbon-rij.
        self::assertStringContainsString('FOR UPDATE', $src);
        // Directe submit geeft een bestaande actieve observatie terug
        // in plaats van opnieuw te versturen.
        self::assertMatchesRegularExpression(
            '/function submitObservation.*?duplicate/s',
            $src
        );
        // Retry hergebruikt dezelfde rij (geen INSERT van een nieuwe
        // observatie in het retry-pad) en behoudt attempts.
        self::assertMatchesRegularExpression(
            '/function retryForWorkorder.*?resolveRetryData/s',
            $src
        );
    }

    public function testMigratieV50UniqueActieveObservatie(): void
    {
        $migration = $this->source('database/migration_v50_carpass_idempotency.sql');
        self::assertStringContainsString('active_workorder_id', $migration);
        self::assertStringContainsString('GENERATED ALWAYS', $migration);
        self::assertStringContainsString('uq_carpass_active_workorder', $migration);
        // Bestaande duplicaten worden eerst geneutraliseerd.
        self::assertStringContainsString('superseded', $migration);

        $runner = $this->source('src/Core/MigrationRunner.php');
        self::assertStringContainsString('migration_v50_carpass_idempotency.sql', $runner);
        foreach (['database/docker_init.sql', 'database/prod_init.sql'] as $init) {
            self::assertStringContainsString(
                'migration_v50_carpass_idempotency.sql',
                $this->source($init),
                $init
            );
        }
    }

    public function testControllerSubmitValideertBodyZoalsQueue(): void
    {
        $src = $this->source('src/Controllers/CarPassController.php');
        self::assertMatchesRegularExpression(
            '/function submit\(.*?queueBody\(\)/s',
            $src
        );
        self::assertStringContainsString('work_description', $src);
        // Validatiefouten zijn 422, upstream-fouten 502.
        self::assertStringContainsString('VALIDATION_ERROR', $src);
    }

    // ── GP-069: log dataminimalisatie + retentie ──

    public function testLogRedactieVerwijdertVinPlaatEnEnterprise(): void
    {
        $redacted = CarPassService::redactLogData([
            'vin' => 'WVWZZZ1KZAW000101',
            'licensePlate' => '1ABC234',
            'enterpriseOrganisation' => '0123456749',
            'odometerReading' => 123456,
            'nested' => ['license_plate' => '1ABC234', 'status' => 'PROCESSED'],
        ]);
        $json = (string) json_encode($redacted);
        self::assertStringNotContainsString('WVWZZZ1KZAW000101', $json);
        self::assertStringNotContainsString('1ABC234', $json);
        self::assertStringNotContainsString('0123456749', $json);
        self::assertStringContainsString('123456', $json);
        self::assertStringContainsString('PROCESSED', $json);

        self::assertSame(
            '/observation/***/status',
            CarPassService::redactLogEndpoint('/observation/abc-123-guid/status')
        );
    }

    public function testLogRetentiePruneOuderDanDertigDagen(): void
    {
        $old = "[2026-11-01 10:00:00] POST /observation → HTTP 200\nRequest: {}\n---\n";
        $new = "[2026-12-19 10:00:00] POST /observation → HTTP 200\nRequest: {}\n---\n";
        $cutoff = (int) strtotime('2026-11-19 00:00:00');
        $pruned = CarPassService::pruneLogContent($old . $new, $cutoff);
        self::assertStringNotContainsString('2026-11-01', $pruned);
        self::assertStringContainsString('2026-12-19', $pruned);
        self::assertSame(30, CarPassService::LOG_RETENTION_DAYS);

        $src = $this->source('src/Services/CarPassService.php');
        self::assertMatchesRegularExpression(
            '/function logRequest.*?redactLogData.*?pruneLogContent/s',
            $src
        );
    }

    // ── Status voor de garagehouder ──

    public function testStatusLabelVoorGaragehouder(): void
    {
        self::assertStringContainsString('wachtrij', CarPassService::statusLabel('queued'));
        self::assertStringContainsString('verstuurd', CarPassService::statusLabel('sending'));
        self::assertStringContainsString('verwerkt', CarPassService::statusLabel('processed'));
        self::assertStringContainsString('probleem', CarPassService::statusLabel('issue'));
        self::assertStringContainsString('mislukt', CarPassService::statusLabel('failed'));
        self::assertStringContainsString(
            'nog niet',
            CarPassService::statusLabel(null)
        );

        $src = $this->source('src/Services/CarPassService.php');
        self::assertMatchesRegularExpression(
            '/function workorderStatus.*?status_label.*?description_pending/s',
            $src
        );
        $frontend = $this->source('frontend/js/modules/wetgeving.js');
        self::assertStringContainsString('sending:', $frontend);
        self::assertStringContainsString('ongoing:', $frontend);
    }
}
