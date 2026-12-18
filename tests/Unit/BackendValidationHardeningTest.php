<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Controllers\AuthController;
use GaragePro\Controllers\CustomerPortalAdminController;
use GaragePro\Controllers\CustomerPortalController;
use GaragePro\Controllers\CrossReferenceController;
use GaragePro\Controllers\HealthController;
use GaragePro\Controllers\ImportLegacyController;
use GaragePro\Core\Request;
use GaragePro\Core\Response;
use GaragePro\Core\Router;
use GaragePro\Validators\CustomerValidator;
use GaragePro\Validators\EmployeeValidator;
use GaragePro\Validators\PlanningValidator;
use GaragePro\Validators\StockValidator;
use GaragePro\Validators\WorkorderValidator;
use PHPUnit\Framework\TestCase;

/**
 * Backend-validatiehardening: kapotte/non-object JSON en array-query-
 * parameters geven één duidelijke fout (400/422) in plaats van stil
 * een lege payload, een TypeError of "Array" als zoekterm. Validators
 * mogen niet crashen of casten op verkeerde types ("21abc" is geen
 * BTW-tarief, true is geen aantal, een array is geen klant-id 1).
 */
class BackendValidationHardeningTest extends TestCase
{
    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $authContext
     */
    private function request(
        string $method,
        string $path,
        array $query = [],
        ?string $body = null,
        array $authContext = []
    ): Request {
        $_SERVER['REQUEST_METHOD'] = $method;
        $_SERVER['REQUEST_URI'] = $path;
        $_GET = $query;
        $_POST = [];
        $request = new Request();
        $bodyProp = new \ReflectionProperty(Request::class, 'body');
        $bodyProp->setValue($request, $body);
        if ($authContext !== []) {
            $request->setAuthContext($authContext);
        }
        return $request;
    }

    /** @return array<string, mixed> */
    private function adminContext(): array
    {
        return ['user_id' => 1, 'role' => 'admin', 'email' => 'admin@garagepro.local'];
    }

    private function errorCode(Response $response): string
    {
        $data = $response->getData();
        if (is_array($data) && isset($data['error']) && is_array($data['error'])) {
            return (string) ($data['error']['code'] ?? '');
        }
        return '';
    }

    public function testInvalidJsonBodyDetection(): void
    {
        $cases = [
            ['{kapot', true],
            ['"alleen tekst"', true],
            ['42', true],
            ['[1,2,3]', true],
            ['{"email":"a@b.be"}', false],
            ['{}', false],
            ['[]', false],
            ['', false],
            [null, false],
        ];
        foreach ($cases as [$body, $expected]) {
            $request = $this->request('POST', '/api/v1/auth/login', [], $body);
            self::assertSame($expected, $request->hasInvalidJsonBody(), 'body: ' . var_export($body, true));
        }
    }

    public function testRouterRejectsInvalidJsonWith400(): void
    {
        $router = new Router();
        $router->post('/api/v1/auth/login', fn() => (new Response())->success(['ok' => true]));

        $response = $router->dispatch($this->request('POST', '/api/v1/auth/login', [], '{kapot'));
        self::assertSame(400, $response->getStatusCode());
        self::assertSame('INVALID_JSON', $this->errorCode($response));

        $ok = $router->dispatch($this->request('POST', '/api/v1/auth/login', [], '{"email":"a@b.be"}'));
        self::assertSame(200, $ok->getStatusCode());
    }

    public function testRouterRejectsArrayQueryParamWith422(): void
    {
        $router = new Router();
        $router->post('/api/v1/auth/login', fn() => (new Response())->success(['ok' => true]));

        $response = $router->dispatch(
            $this->request('POST', '/api/v1/auth/login', ['q' => ['x']], '{}')
        );
        self::assertSame(422, $response->getStatusCode());
        self::assertSame('VALIDATION_ERROR', $this->errorCode($response));
    }

    public function testRouterMethodNotAllowedWithAllowHeader(): void
    {
        $router = new Router();
        $router->post('/api/v1/auth/login', fn() => (new Response())->success(['ok' => true]));

        $response = $router->dispatch($this->request('GET', '/api/v1/auth/login'));
        self::assertSame(405, $response->getStatusCode());
        self::assertSame('METHOD_NOT_ALLOWED', $this->errorCode($response));
        self::assertSame('POST', $response->getHeaders()['Allow'] ?? null);
    }

    public function testRouterPublicPrefixNeedsPathBoundary(): void
    {
        $router = new Router();
        $router->post('/api/v1/auth/login', fn() => (new Response())->success(['ok' => true]));

        // /auth/loginextra is geen publieke route: auth vereist (401),
        // geen stille doorgang onder de login-prefix.
        $response = $router->dispatch($this->request('POST', '/api/v1/auth/loginextra', [], '{}'));
        self::assertSame(401, $response->getStatusCode());
    }

    public function testRouterUnknownPublicPathIsDutch404(): void
    {
        $router = new Router();
        $response = $router->dispatch($this->request('GET', '/api/v1/webhooks/onbekend'));
        self::assertSame(404, $response->getStatusCode());
        $data = $response->getData();
        self::assertIsArray($data);
        self::assertSame('Route niet gevonden', $data['error']['message'] ?? null);
    }

    public function testValidationErrorIs422Dutch(): void
    {
        $response = (new Response())->validationError(['name' => ['verplicht']]);
        self::assertSame(422, $response->getStatusCode());
        $data = $response->getData();
        self::assertIsArray($data);
        self::assertSame('Validatie mislukt', $data['error']['message'] ?? null);
    }

    public function testCsvFilenameCannotInjectHeaders(): void
    {
        $response = (new Response())->csv("a;b\n", "kwaad\"\r\nX-Injected: 1.csv");
        $disposition = $response->getHeaders()['Content-Disposition'] ?? '';
        self::assertStringNotContainsString("\r", $disposition);
        self::assertStringNotContainsString("\n", $disposition);
        self::assertStringNotContainsString('X-Injected: 1', $disposition);
    }

    public function testEmployeeStartDateValidates(): void
    {
        // Regressie: de foutmelding werd als datumformaat meegegeven,
        // waardoor élke startdatum ongeldig was.
        $valid = new EmployeeValidator(true);
        self::assertTrue($valid->validate(['name' => 'Peeters', 'start_date' => '2026-01-15']));

        $invalid = new EmployeeValidator(true);
        self::assertFalse($invalid->validate(['name' => 'Peeters', 'start_date' => '15-01-2026']));
        self::assertStringContainsString(
            'Startdatum',
            implode(' ', $invalid->getErrors()['start_date'] ?? [])
        );
    }

    public function testValidatorsRejectWrongTypesWithoutCrashing(): void
    {
        $customer = new CustomerValidator();
        self::assertFalse($customer->validate(['name' => ['array'], 'vat_number' => ['x']]));

        $stock = new StockValidator(true);
        self::assertFalse($stock->validate([
            'part_name' => 'Filter',
            'part_code' => 'F1',
            'vat_percentage' => '21abc',
            'quantity' => true,
            'ean' => ['123'],
        ]));
        $stockOk = new StockValidator(true);
        self::assertTrue($stockOk->validate([
            'part_name' => 'Filter',
            'part_code' => 'F1',
            'vat_percentage' => 21,
            'quantity' => 3,
        ]));

        $planning = new PlanningValidator();
        self::assertFalse($planning->validate([
            'employee_id' => 1,
            'date' => '2026-01-15',
            'title' => 'Afspraak',
            'start_time' => '99:99',
        ]));
        $planningOk = new PlanningValidator();
        self::assertTrue($planningOk->validate([
            'employee_id' => 1,
            'date' => '2026-01-15',
            'title' => 'Afspraak',
            'start_time' => '23:59',
            'end_time' => '23:59:59',
        ]));

        // Array als customer_id mag geen FK-check op id 1 worden.
        $workorder = new WorkorderValidator(true);
        self::assertFalse($workorder->validate([
            'customer_id' => [1],
            'vehicle_id' => 1,
            'description' => 'Onderhoud',
            'status' => ['OPEN'],
        ]));
    }

    public function testAuthLoginRejectsArrayCredentialsWith422(): void
    {
        $request = $this->request(
            'POST',
            '/api/v1/auth/login',
            [],
            (string) json_encode(['email' => ['a@b.be'], 'password' => 'geheim'])
        );
        $response = (new AuthController($request))->login();
        self::assertSame(422, $response->getStatusCode());
    }

    public function testStrictBooleanFieldsRejectStringFalse(): void
    {
        // (bool)"false" === true keerde de bedoeling om.
        $legacy = $this->request(
            'POST',
            '/api/v1/import/legacy-invoices',
            [],
            (string) json_encode(['execute' => 'false']),
            $this->adminContext()
        );
        self::assertSame(422, (new ImportLegacyController($legacy))->legacyInvoices()->getStatusCode());

        $toggle = $this->request(
            'POST',
            '/api/v1/portal-admin/invoices/1/visibility',
            [],
            (string) json_encode(['visible' => 'false']),
            $this->adminContext()
        );
        self::assertSame(422, (new CustomerPortalAdminController($toggle))->toggleVisibility(1)->getStatusCode());
    }

    public function testPortalChangePasswordRejectsArrayTypes(): void
    {
        $request = $this->request(
            'POST',
            '/api/v1/portal/change-password',
            [],
            (string) json_encode(['current_password' => ['x'], 'new_password' => 'Nieuw1234']),
            ['portal' => true, 'portal_account_id' => 1, 'customer_id' => 1]
        );
        self::assertSame(422, (new CustomerPortalController($request))->changePassword()->getStatusCode());
    }

    public function testCrossReferenceSectionsAreRoleGated(): void
    {
        $controller = new CrossReferenceController($this->request('GET', '/api/v1/cross-reference/customer/1'));
        $gate = new \ReflectionMethod($controller, 'gateSections');
        $result = [
            'vehicles' => [['id' => 1]],
            'invoices' => [['id' => 2, 'total_amount' => 100]],
            'summary' => ['vehicles' => 1, 'invoices' => 1],
        ];
        $map = ['vehicles' => 'vehicle', 'invoices' => 'invoice'];

        // Monteur: voertuigen wel, factuurbedragen niet.
        $monteur = $gate->invoke($controller, $result, 'monteur', $map);
        self::assertCount(1, $monteur['vehicles']);
        self::assertSame([], $monteur['invoices']);
        self::assertSame(0, $monteur['summary']['invoices']);

        // Admin ziet alles.
        $admin = $gate->invoke($controller, $result, 'admin', $map);
        self::assertCount(1, $admin['invoices']);
    }

    public function testPortalInviteRejectsArrayCustomerId(): void
    {
        $request = $this->request(
            'POST',
            '/api/v1/portal-admin/invite',
            [],
            (string) json_encode(['customer_id' => [1], 'email' => 'klant@example.be']),
            $this->adminContext()
        );
        self::assertSame(422, (new CustomerPortalAdminController($request))->invite()->getStatusCode());
    }

    public function testHealthCheckForbiddenForNonAdmin(): void
    {
        $request = $this->request(
            'GET',
            '/api/v1/health',
            [],
            null,
            ['user_id' => 2, 'role' => 'monteur', 'email' => 'monteur@garagepro.local']
        );
        self::assertSame(403, (new HealthController($request))->check()->getStatusCode());
    }
}
