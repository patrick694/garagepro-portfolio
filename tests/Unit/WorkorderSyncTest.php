<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Services\WorkorderSyncService;
use PHPUnit\Framework\TestCase;

/**
 * Sync-ronde Belgische wetgeving: notify-ready guard, payment-link
 * beslissing en inspectie-validatie. Pure logica, geen DB nodig;
 * de controller-queries zelf zijn dunne schillen hieromheen.
 */
class WorkorderSyncTest extends TestCase
{
    // ── notify-ready guard ──────────────────────────────────────────

    public function testNotifyReadyOnlyCompletedOrInvoiced(): void
    {
        self::assertTrue(WorkorderSyncService::canNotifyReady('COMPLETED'));
        self::assertTrue(WorkorderSyncService::canNotifyReady('INVOICED'));
        self::assertTrue(WorkorderSyncService::canNotifyReady('completed'));
        foreach (['OPEN', 'IN_PROGRESS', 'WAITING_PARTS', 'WAITING_APPROVAL', 'CANCELLED', '', null] as $s) {
            self::assertFalse(WorkorderSyncService::canNotifyReady($s), (string) $s);
        }
    }

    // ── payment-link beslissing ─────────────────────────────────────

    public function testPaymentLinkNeedsInvoice(): void
    {
        $d = WorkorderSyncService::paymentLinkDecision(null, ['is_active' => 1]);
        self::assertFalse($d['ok']);
        self::assertSame('no_invoice', $d['reason']);
    }

    public function testPaymentLinkNeedsActivePortalAccount(): void
    {
        $invoice = ['id' => 7, 'invoice_number' => 'F-2026-0007'];
        self::assertSame(
            'no_portal_account',
            WorkorderSyncService::paymentLinkDecision($invoice, null)['reason']
        );
        self::assertSame(
            'no_portal_account',
            WorkorderSyncService::paymentLinkDecision($invoice, ['is_active' => 0])['reason']
        );
        self::assertTrue(
            WorkorderSyncService::paymentLinkDecision($invoice, ['is_active' => 1])['ok']
        );
    }

    public function testPortalInvoiceLink(): void
    {
        self::assertSame(
            'https://garage.example/app/portaal/?invoice=7',
            WorkorderSyncService::portalInvoiceLink('https://garage.example/', 7)
        );
    }

    // ── inspectie-items ─────────────────────────────────────────────

    public function testInspectionItemsFromJsonString(): void
    {
        $parsed = WorkorderSyncService::parseInspectionItems(
            '[{"item":"Remmen","result":"actie"},{"item":"Banden","result":"ok"}]'
        );
        self::assertSame([], $parsed['errors']);
        self::assertSame(
            [['item' => 'Remmen', 'result' => 'actie'], ['item' => 'Banden', 'result' => 'ok']],
            $parsed['items']
        );
    }

    public function testInspectionItemsRejectsInvalid(): void
    {
        foreach (
            [
            'geen json',
            '[]',
            '[{"item":"","result":"ok"}]',
            '[{"item":"Remmen","result":"kapot"}]',
            '[{"result":"ok"}]',
            '[{"item":"Remmen"}]',
            '[42]',
            null,
            42,
            ] as $raw
        ) {
            $parsed = WorkorderSyncService::parseInspectionItems($raw);
            self::assertNotSame([], $parsed['errors'], var_export($raw, true));
            self::assertSame([], $parsed['items']);
        }
    }

    public function testInspectionNeedsApproval(): void
    {
        $ok = [['item' => 'Remmen', 'result' => 'ok']];
        self::assertFalse(WorkorderSyncService::needsApproval($ok, ''));
        self::assertTrue(WorkorderSyncService::needsApproval($ok, 'Extra werk: remblokken'));
        self::assertTrue(WorkorderSyncService::needsApproval(
            [['item' => 'Remmen', 'result' => 'aandacht']],
            ''
        ));
    }

    // ── foto-validatie ──────────────────────────────────────────────

    public function testPhotoValidationRejectsBadUploads(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'gp_photo_');
        self::assertIsString($tmp);
        file_put_contents($tmp, 'dit is geen afbeelding');
        try {
            $base = ['name' => 'foto.jpg', 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => 22];
            // MIME past niet bij extensie (tekst als .jpg).
            self::assertNotNull(WorkorderSyncService::validatePhoto($base)['error']);
            // Ongeldige extensie.
            self::assertNotNull(WorkorderSyncService::validatePhoto(
                array_merge($base, ['name' => 'shell.php'])
            )['error']);
            // Te groot.
            self::assertNotNull(WorkorderSyncService::validatePhoto(
                array_merge($base, ['size' => WorkorderSyncService::MAX_PHOTO_BYTES + 1])
            )['error']);
            // Upload-fout / leeg / kapotte structuur.
            self::assertNotNull(WorkorderSyncService::validatePhoto(
                array_merge($base, ['error' => UPLOAD_ERR_PARTIAL])
            )['error']);
            self::assertNotNull(WorkorderSyncService::validatePhoto(
                array_merge($base, ['size' => 0])
            )['error']);
            self::assertNotNull(WorkorderSyncService::validatePhoto([])['error']);
        } finally {
            @unlink($tmp);
        }
    }

    public function testPhotoValidationAcceptsRealPng(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'gp_photo_');
        self::assertIsString($tmp);
        // 1x1 transparante PNG.
        file_put_contents($tmp, base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8Xw8AAwMCAO+ip1sAAAAASUVORK5CYII='
        ));
        try {
            $check = WorkorderSyncService::validatePhoto([
                'name' => 'inspectie.PNG',
                'tmp_name' => $tmp,
                'error' => UPLOAD_ERR_OK,
                'size' => (int) filesize($tmp),
            ]);
            self::assertNull($check['error']);
            self::assertSame('png', $check['ext']);
        } finally {
            @unlink($tmp);
        }
    }

    public function testNormalizePhotoUploads(): void
    {
        self::assertSame([], WorkorderSyncService::normalizePhotoUploads(null));
        self::assertSame([], WorkorderSyncService::normalizePhotoUploads(
            ['name' => '', 'tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE, 'size' => 0]
        ));
        $multi = WorkorderSyncService::normalizePhotoUploads([
            'name' => ['a.jpg', ''],
            'type' => ['image/jpeg', ''],
            'tmp_name' => ['/tmp/a', ''],
            'error' => [UPLOAD_ERR_OK, UPLOAD_ERR_NO_FILE],
            'size' => [123, 0],
        ]);
        self::assertCount(1, $multi);
        self::assertSame('a.jpg', $multi[0]['name']);
    }

    // ── routes + migratie aanwezig (contract-bewaking) ─────────────

    public function testSyncRoutesAndMigrationExist(): void
    {
        $root = dirname(__DIR__, 2);
        $routes = (string) file_get_contents($root . '/routes/workorders.php');
        self::assertStringContainsString("'/api/v1/workorders/{id}/notify-ready'", $routes);
        self::assertStringContainsString("'/api/v1/workorders/{id}/payment-link'", $routes);
        self::assertStringContainsString("'/api/v1/workorders/{id}/inspection'", $routes);

        $migration = $root . '/database/migration_v40_workorder_inspections.sql';
        self::assertFileExists($migration);
        self::assertStringContainsString(
            'CREATE TABLE IF NOT EXISTS workorder_inspections',
            (string) file_get_contents($migration)
        );
        self::assertStringContainsString(
            'workorder_inspections',
            (string) file_get_contents($root . '/database/docker_init.sql')
        );
    }

    public function testAuditLogAcceptsPerPageAlias(): void
    {
        $src = (string) file_get_contents(
            dirname(__DIR__, 2) . '/src/Controllers/AuditLogController.php'
        );
        self::assertStringContainsString("getQuery('per_page')", $src);
    }
}
