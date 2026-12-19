<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Controllers\JobWorkerController;
use GaragePro\Controllers\WorkorderController;
use GaragePro\Core\Request;
use PHPUnit\Framework\TestCase;

/**
 * Foutcontract-ronde: 400 is alleen nog INVALID_JSON. Domein-/state-
 * fouten zijn 422 (INVALID_TRANSITION, INVALID_TOKEN, INVALID_CODA,
 * NO_PORTAL_ACCOUNT, UPLOAD_ERROR), conflicten 409 (ALREADY_DELETED,
 * ALREADY_SIGNED) en upstream-fouten (CarPass/Peppol) 502 i.p.v. de
 * oude default-400. Daarnaast: paginatie-/limit-clamps op paden die
 * getPaginationParams() bypassen (orders, CODA, jobs) en een guard
 * tegen jobs-purge met days<=0 (wiste alle afgeronde jobs).
 */
class BackendErrorContractTest extends TestCase
{
    /** @param array<string, mixed> $query */
    private function request(string $method, string $path, array $query = [], ?string $body = null): Request
    {
        $_SERVER['REQUEST_METHOD'] = $method;
        $_SERVER['REQUEST_URI'] = $path;
        $_GET = $query;
        $_POST = [];
        $request = new Request();
        $bodyProp = new \ReflectionProperty(Request::class, 'body');
        $bodyProp->setValue($request, $body);
        $request->setAuthContext(['user_id' => 1, 'role' => 'admin', 'email' => 'admin@garagepro.local']);
        return $request;
    }

    private function src(string $relative): string
    {
        $path = dirname(__DIR__, 2) . '/' . $relative;
        self::assertFileExists($path);
        return (string) file_get_contents($path);
    }

    public function testNoExplicit400OutsideInvalidJson(): void
    {
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/src')
        );
        $checked = 0;
        foreach ($files as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $checked++;
            foreach (file($file->getPathname()) ?: [] as $line) {
                if (str_contains($line, ', 400)') && !str_contains($line, 'INVALID_JSON')) {
                    self::fail($file->getFilename() . ': expliciete 400 buiten INVALID_JSON: ' . trim($line));
                }
            }
        }
        self::assertGreaterThan(50, $checked);
    }

    public function testInvalidTransitionIs422Everywhere(): void
    {
        foreach (['src/Controllers/WorkorderController.php', 'src/Controllers/WorkorderRevisionController.php'] as $f) {
            foreach (explode("\n", $this->src($f)) as $line) {
                if (str_contains($line, 'INVALID_TRANSITION')) {
                    self::assertStringContainsString(', 422)', $line, $f);
                }
            }
        }
    }

    public function testConflictAndUpstreamStatuses(): void
    {
        self::assertStringContainsString("'ALREADY_DELETED', [], 409", $this->src('src/Controllers/CashbookController.php'));
        self::assertStringContainsString("'ALREADY_SIGNED', [], 409", $this->src('src/Controllers/CustomerPortalAdminController.php'));
        self::assertStringContainsString("'NO_PORTAL_ACCOUNT', [], 422", $this->src('src/Controllers/CustomerPortalAdminController.php'));
        foreach (['src/Controllers/CarPassController.php', 'src/Controllers/PeppolController.php'] as $f) {
            foreach (explode("\n", $this->src($f)) as $line) {
                if (str_contains($line, "\$result['error']")) {
                    self::assertStringContainsString(', [], 502)', $line, $f . ': upstream-fout moet 502 zijn');
                }
            }
        }
        // GP-068/GP-069: Car-Pass submit mapt validatie 422, al-bezig
        // 409 en upstream (default) 502 in submitError().
        $carpass = $this->src('src/Controllers/CarPassController.php');
        self::assertStringContainsString("'ALREADY_SENDING' => 409", $carpass);
        self::assertStringContainsString('default => 502', $carpass);
    }

    public function testChangeStatusRejectsNonStringStatusAndReason(): void
    {
        foreach (['{"status":["OPEN"]}', '{"status":42}', '{"status":"  "}', '{"status":"OPEN","reason":["x"]}'] as $body) {
            $request = $this->request('POST', '/api/v1/workorders/1/change-status', [], $body);
            $request->setParams(['id' => '1']);
            $response = (new WorkorderController($request))->changeStatus();
            self::assertSame(422, $response->getStatusCode(), $body);
        }
    }

    public function testJobsPurgeRejectsNonPositiveDays(): void
    {
        foreach (['0', '-5', 'abc', '99999'] as $days) {
            $request = $this->request('DELETE', '/api/v1/jobs/purge', ['days' => $days]);
            $response = (new JobWorkerController($request))->purge();
            self::assertSame(422, $response->getStatusCode(), 'days=' . $days);
        }
    }

    public function testPaginationClampsPresent(): void
    {
        self::assertStringContainsString(
            "min(max(1, (int)(\$this->getRequest()->getQuery('per_page') ?? 20)), 100)",
            $this->src('src/Controllers/OrderController.php')
        );
        $coda = $this->src('src/Services/CodaService.php');
        self::assertSame(3, substr_count($coda, '$perPage = min(max(1, $perPage), 100);'));
        $jobs = $this->src('src/Services/JobQueue.php');
        self::assertStringContainsString('$daysOld = max(1, min($daysOld, 3650));', $jobs);
        self::assertStringContainsString('$limit = max(1, min($limit, 200));', $jobs);
    }

    public function testStatusHistoryJoinHasExplicitCollate(): void
    {
        // Zonder COLLATE: SQLSTATE 1267 (unicode_ci vs general_ci) -> 500.
        $service = $this->src('src/Services/WorkorderStatusService.php');
        self::assertSame(2, substr_count($service, 'COLLATE utf8mb4_unicode_ci'));
        self::assertFileExists(
            dirname(__DIR__, 2) . '/database/migration_v38_status_definitions_collation.sql'
        );
    }
}
