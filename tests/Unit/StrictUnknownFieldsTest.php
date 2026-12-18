<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Core\Controller;
use GaragePro\Services\CarPassService;
use GaragePro\Services\CodaService;
use GaragePro\Services\DivService;
use GaragePro\Services\OrderService;
use GaragePro\Services\PeppolService;
use GaragePro\Services\SepayService;
use PHPUnit\Framework\TestCase;

/**
 * Strict unknown-fields: onbekende payload-velden geven 422 op alle
 * CRUD/custom controllers i.p.v. stil gedropt te worden.
 */
class StrictUnknownFieldsTest extends TestCase
{
    private function src(string $rel): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $rel);
    }

    public function testUnknownFieldsPure(): void
    {
        self::assertSame([], Controller::unknownFields(['name' => 'x'], ['name', 'email']));
        self::assertSame(
            ['naam', 'extra'],
            Controller::unknownFields(['name' => 'x', 'naam' => 'y', 'extra' => 1], ['name'])
        );
        self::assertSame([], Controller::unknownFields([], ['name']));
    }

    public function testStrictIsDefaultForAllResources(): void
    {
        $code = $this->src('src/Controllers/ResourceController.php');
        self::assertStringContainsString('protected bool $strictFields = true;', $code);
        // Geen enkele resource zet het weer uit.
        foreach (glob(dirname(__DIR__, 2) . '/src/Controllers/*.php') ?: [] as $file) {
            self::assertStringNotContainsString(
                'strictFields = false',
                (string) file_get_contents($file),
                basename($file)
            );
        }
    }

    public function testCustomControllersRejectUnknownFields(): void
    {
        $expect = [
            'ContractController.php' => 1,
            'CustomerController.php' => 1,
            'EmployeeController.php' => 2,
            'StockController.php' => 2,
            'TimeEntryController.php' => 2,
            'InvoiceController.php' => 2,
            'WorkorderController.php' => 3,
            'GarageRegisterController.php' => 2,
            'OrderController.php' => 5,
            'SupplierController.php' => 4,
            'UserController.php' => 2,
            'SettingsController.php' => 1,
            'WorkorderRevisionController.php' => 2,
            'DivController.php' => 1,
            'SepayController.php' => 1,
            'CarPassController.php' => 1,
            'PeppolController.php' => 1,
            'CodaController.php' => 1,
            // Resterende controllers (batch 3).
            'BackupController.php' => 1,
            'EmailController.php' => 1,
            'GoogleCalendarController.php' => 4,
            'ImportController.php' => 3,
            'ImportIncomingController.php' => 1,
            'ImportLegacyController.php' => 1,
            'InAppNotificationController.php' => 5,
            'NotificationController.php' => 2,
            'WebhookController.php' => 1,
        ];
        foreach ($expect as $file => $min) {
            $code = $this->src('src/Controllers/' . $file);
            $count = substr_count($code, 'rejectUnknownFields(')
                + substr_count($code, 'unknownFieldsError(');
            self::assertGreaterThanOrEqual($min, $count, $file);
        }
    }

    public function testRemainingControllersAllowedFields(): void
    {
        // Backup-restore accepteert de eigen export ongewijzigd (roundtrip):
        // metadata-velden van de export staan in de whitelist.
        $backup = $this->src('src/Controllers/BackupController.php');
        foreach (['tables', 'mode', 'version', 'created_at', 'created_by', 'tables_included', 'note'] as $f) {
            self::assertStringContainsString("'{$f}'", $backup, $f);
        }
        // E-mail: frontend testmail stuurt to/subject/body; html is het
        // gedocumenteerde optionele veld.
        $email = $this->src('src/Controllers/EmailController.php');
        self::assertStringContainsString("['to', 'subject', 'body', 'html']", $email);
        $js = $this->src('frontend/js/modules/instellingen.js');
        self::assertStringContainsString(
            "apiFetch('email/send','','POST',{to, subject:",
            $js
        );
        // Google-import gebruikt camelCase dateFrom/dateTo (gedocumenteerd).
        $gcal = $this->src('src/Controllers/GoogleCalendarController.php');
        self::assertStringContainsString("['dateFrom', 'dateTo']", $gcal);
        // Webhook: strikt pas ná de handtekeningcontrole.
        $webhook = $this->src('src/Controllers/WebhookController.php');
        $sigPos = strpos($webhook, 'validateWebhookSignature($data)');
        $strictPos = strpos($webhook, 'unknownFieldsError(');
        self::assertNotFalse($sigPos);
        self::assertNotFalse($strictPos);
        self::assertLessThan($strictPos, $sigPos);
        foreach (['event_type', 'order_reference', 'status'] as $f) {
            self::assertStringContainsString("'{$f}'", $webhook, $f);
        }
        // InAppNotificationService gebruikt notifications.deleted_at;
        // migratie v37 voegt de ontbrekende kolom toe (anders 500 op
        // elk app-notifications endpoint).
        $migration = $this->src('database/migration_v37_notifications_deleted_at.sql');
        self::assertStringContainsString('ADD COLUMN IF NOT EXISTS deleted_at', $migration);
        $init = $this->src('database/docker_init.sql');
        self::assertStringContainsString("('migration_v37_notifications_deleted_at.sql')", $init);
        $runner = $this->src('src/Core/MigrationRunner.php');
        self::assertStringContainsString(
            "'migration_v37_notifications_deleted_at.sql' => ['column', 'notifications', 'deleted_at']",
            $runner
        );
        // Import-upload: alleen het multipart file-veld.
        $import = $this->src('src/Controllers/ImportController.php');
        self::assertStringContainsString('unknownFieldsError($_FILES', $import);
        self::assertStringContainsString('unknownFieldsError($_POST', $import);
    }

    public function testSettingsFieldsMatchFrontendPayloads(): void
    {
        // Velden die de frontend echt stuurt, moeten toegestaan zijn.
        self::assertContains('enterprise_number', DivService::SETTINGS_FIELDS);
        self::assertContains('webdiv_password', DivService::SETTINGS_FIELDS);
        self::assertContains('login', SepayService::SETTINGS_FIELDS);
        self::assertContains('auto_mark_paid', SepayService::SETTINGS_FIELDS);
        self::assertContains('enterprise_number', CarPassService::SETTINGS_FIELDS);
        self::assertContains('peppol_id', PeppolService::SETTINGS_FIELDS);
        self::assertContains('api_key', PeppolService::SETTINGS_FIELDS);
        self::assertContains('auto_reconcile_threshold', CodaService::SETTINGS_FIELDS);
        // Dode frontend-velden zijn verwijderd, niet stiekem toegestaan.
        $js = $this->src('frontend/js/modules/instellingen.js');
        self::assertStringNotContainsString('api_secret', $js);
        self::assertStringNotContainsString('api_endpoint', $js);
        self::assertStringNotContainsString('sepay-apikey', $js);
        $html = $this->src('frontend/index.html');
        self::assertStringNotContainsString('peppol-endpoint', $html);
        self::assertStringNotContainsString('nbes-status', $html);
    }

    public function testOrderCreateStrictAndDescriptionAlias(): void
    {
        // Status is server-side bij aanmaak: niet in de client-lijst.
        self::assertNotContains('status', OrderService::ORDER_UPDATE_ALLOWED);
        $js = $this->src('frontend/js/modules/overige.js');
        self::assertStringNotContainsString('nbes-status', $js);
        $svc = $this->src('src/Services/OrderService.php');
        self::assertStringContainsString("\$item['part_name'] = \$item['description'];", $svc);
    }

    public function testSupplierRepositoryWhitelistsColumns(): void
    {
        $repo = $this->src('src/Repositories/Implementations/MySQLSupplierRepository.php');
        // update + addContact filteren client-keys op bekende kolommen.
        self::assertGreaterThanOrEqual(3, substr_count($repo, 'array_intersect_key'));
    }
}
