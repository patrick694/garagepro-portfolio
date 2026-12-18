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
        ];
        foreach ($expect as $file => $min) {
            $code = $this->src('src/Controllers/' . $file);
            $count = substr_count($code, 'rejectUnknownFields(')
                + substr_count($code, 'unknownFieldsError(');
            self::assertGreaterThanOrEqual($min, $count, $file);
        }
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
