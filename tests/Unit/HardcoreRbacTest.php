<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Config\Permissions;
use PHPUnit\Framework\TestCase;

/**
 * Hardcore batch 3: RBAC veldlekken, ?all=1 admin-only,
 * integratie-instellingen admin-only, credentials alleen maskers.
 */
class HardcoreRbacTest extends TestCase
{
    private function src(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $path);
    }

    public function testIntegrationSettingsAdminOnly(): void
    {
        foreach (
            [
            ['peppol', 'getSettings'], ['peppol', 'updateSettings'],
            ['peppol', 'testConnection'],
            ['carpass', 'getSettings'], ['carpass', 'updateSettings'],
            ['carpass', 'testConnection'],
            ['coda', 'getSettings'], ['coda', 'updateSettings'],
            ['div', 'getSettings'], ['div', 'updateSettings'],
            ['div', 'testConnection'],
            ['google', 'auth'], ['google', 'disconnect'],
            ['sepay', 'getSettings'], ['supplier', 'credentials'],
            ] as [$resource, $action]
        ) {
            foreach (['receptie', 'monteur', 'boekhouding'] as $role) {
                self::assertFalse(
                    Permissions::check($resource, $action, $role),
                    "$role mag $resource.$action niet"
                );
            }
            self::assertTrue(Permissions::check($resource, $action, 'admin'));
        }
        // Operationeel blijft werken.
        self::assertTrue(Permissions::check('carpass', 'submit', 'receptie'));
        self::assertTrue(Permissions::check('peppol', 'send', 'boekhouding'));
        self::assertTrue(Permissions::check('google', 'sync', 'receptie'));
        self::assertTrue(Permissions::check('coda', 'import', 'boekhouding'));
    }

    public function testReportsAndRegisterExport(): void
    {
        self::assertFalse(Permissions::check('report', 'index', 'receptie'));
        self::assertTrue(Permissions::check('report', 'index', 'boekhouding'));
        self::assertFalse(Permissions::check('garage_register', 'export', 'boekhouding'));
        self::assertTrue(Permissions::check('garage_register', 'export', 'receptie'));
    }

    public function testAllDumpAdminOnly(): void
    {
        foreach (
            [
            'src/Controllers/ResourceController.php',
            'src/Controllers/SupplierController.php',
            'src/Controllers/OrderController.php',
            'src/Controllers/InvoiceController.php',
            'src/Controllers/WorkorderController.php',
            'src/Controllers/GarageRegisterController.php',
            ] as $file
        ) {
            $src = $this->src($file);
            self::assertStringContainsString("requireRole('admin')", $src, $file);
        }
    }

    public function testSensitiveFieldFilters(): void
    {
        self::assertStringContainsString(
            "'hourly_rate' => ['boekhouding']",
            $this->src('src/Controllers/EmployeeController.php')
        );
        self::assertStringContainsString(
            'sensitiveFields',
            $this->src('src/Controllers/CustomerController.php')
        );
        self::assertStringContainsString(
            "'purchase_price'",
            $this->src('src/Controllers/StockController.php')
        );
        self::assertStringContainsString(
            "'total_cost' => ['boekhouding']",
            $this->src('src/Controllers/WorkorderController.php')
        );
        self::assertStringContainsString(
            'filterFieldsForRole',
            $this->src('src/Core/Controller.php')
        );
        self::assertStringContainsString(
            'stripMonteurFields',
            $this->src('src/Controllers/CrossReferenceController.php')
        );
        // Supplier/order financiële velden.
        self::assertStringContainsString(
            "'iban' => ['receptie', 'boekhouding']",
            $this->src('src/Controllers/SupplierController.php')
        );
        self::assertStringContainsString(
            "'total_price' => ['receptie', 'boekhouding']",
            $this->src('src/Controllers/OrderController.php')
        );
    }

    public function testSupplierCredentialsMaskedOnly(): void
    {
        $service = $this->src('src/Services/SupplierService.php');
        self::assertStringContainsString('has_', $service);
        self::assertStringContainsString('_masked', $service);
        self::assertStringContainsString("unset(\$row[\$field])", $service);
        // Masker terugsturen overschrijft het secret niet.
        self::assertStringContainsString('preg_match', $service);
    }
}
