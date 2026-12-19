<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Config\BootGuard;
use GaragePro\Core\Auth;
use GaragePro\Core\Database;
use GaragePro\Core\Request;
use GaragePro\Core\Router;
use GaragePro\Exceptions\DatabaseException;
use GaragePro\Repositories\Interfaces\SupplierRepositoryInterface;
use GaragePro\Services\SupplierService;
use PHPUnit\Framework\TestCase;

/**
 * Regressietests master-audit batch GP-036/GP-053/GP-054:
 * - GP-036: DatabaseException behoudt SQLSTATE/driver-code/previous,
 *   zodat duplicate-retries en factuur-422 weer leven (geen 500).
 * - GP-053: token-revocatie (token_version) en must-change gelden
 *   ook op de publieke cron-prefixen automation/jobs.
 * - GP-054: APP_ENV is fail-closed (whitelist development/testing);
 *   typefout/ontbrekend = productie-gedrag.
 */
final class Gp036053054Test extends TestCase
{
    private \PDO $db;
    private mixed $previousConnection = null;
    /** @var array<string, mixed> */
    private array $previousEnv = [];
    /** @var array<string, mixed> */
    private array $previousServer = [];

    protected function setUp(): void
    {
        $this->db = new \PDO('sqlite::memory:');
        $this->db->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $this->db->setAttribute(\PDO::ATTR_DEFAULT_FETCH_MODE, \PDO::FETCH_ASSOC);
        $this->db->exec(
            'CREATE TABLE users (
                id INTEGER PRIMARY KEY, email TEXT, role TEXT,
                is_active INTEGER, token_version INTEGER,
                must_change_password INTEGER)'
        );
        $this->db->exec(
            "INSERT INTO users VALUES (1, 'admin@test.local', 'admin', 1, 2, 0)"
        );
        $prop = new \ReflectionProperty(Database::class, 'connection');
        $this->previousConnection = $prop->getValue();
        $prop->setValue(null, $this->db);

        foreach (['APP_ENV', 'DEMO_MODE'] as $key) {
            $this->previousEnv[$key] = $_ENV[$key] ?? null;
        }
        foreach (['REQUEST_METHOD', 'REQUEST_URI', 'HTTP_AUTHORIZATION', 'HTTP_X_CRON_KEY'] as $key) {
            $this->previousServer[$key] = $_SERVER[$key] ?? null;
            unset($_SERVER[$key]);
        }
        $_GET = [];
        $_POST = [];
    }

    protected function tearDown(): void
    {
        $prop = new \ReflectionProperty(Database::class, 'connection');
        $prop->setValue(null, $this->previousConnection);
        foreach ($this->previousEnv as $key => $value) {
            if ($value === null) {
                unset($_ENV[$key]);
            } else {
                $_ENV[$key] = $value;
            }
        }
        foreach ($this->previousServer as $key => $value) {
            if ($value === null) {
                unset($_SERVER[$key]);
            } else {
                $_SERVER[$key] = $value;
            }
        }
        $_GET = [];
        $_POST = [];
    }

    // ── GP-036 ──────────────────────────────────────────────────────

    public function testDatabaseExceptionBehoudtSqlStateEnPrevious(): void
    {
        $this->db->exec('CREATE TABLE codes (code TEXT UNIQUE)');
        Database::execute("INSERT INTO codes VALUES ('A-1')");
        try {
            Database::execute("INSERT INTO codes VALUES ('A-1')");
            self::fail('duplicate moet DatabaseException geven');
        } catch (DatabaseException $e) {
            self::assertSame('23000', $e->sqlState());
            self::assertTrue($e->isDuplicateEntry());
            self::assertInstanceOf(\PDOException::class, $e->getPrevious());
            // Generieke message: geen SQL-internals naar de API.
            self::assertSame('Database query mislukt', $e->getMessage());
        }

        // Niet-duplicate DB-fout: geen duplicate, wel SQLSTATE.
        try {
            Database::execute('INSERT INTO ontbrekende_tabel VALUES (1)');
            self::fail('ontbrekende tabel moet DatabaseException geven');
        } catch (DatabaseException $e) {
            self::assertFalse($e->isDuplicateEntry());
            self::assertNotNull($e->sqlState());
        }

        // Trigger-weigering (MySQL 45000) herkenbaar voor factuur-422.
        $trigger = new DatabaseException('Database query mislukt', '45000', 1644);
        self::assertTrue($trigger->hasSqlState('23000', '45000'));
        self::assertFalse($trigger->isDuplicateEntry());
    }

    /**
     * Fake repository: eerste create(s) falen met $failure, daarna id 42.
     *
     * @return SupplierRepositoryInterface&object{attempts: int, numbers: string[]}
     */
    private function supplierRepo(
        \Throwable $failure,
        int $failures
    ): SupplierRepositoryInterface {
        return new class ($failure, $failures) implements SupplierRepositoryInterface {
            public int $attempts = 0;
            /** @var string[] */
            public array $numbers = [];

            public function __construct(
                private \Throwable $failure,
                private int $failures
            ) {
            }

            public function create(array $data): int
            {
                $this->attempts++;
                $this->numbers[] = (string) $data['supplier_number'];
                if ($this->attempts <= $this->failures) {
                    throw $this->failure;
                }
                return 42;
            }

            public function generateSupplierNumber(): string
            {
                return 'L-' . str_pad((string) ($this->attempts + 1), 4, '0', STR_PAD_LEFT);
            }

            public function findAll(): array
            {
                return [];
            }

            public function findById(int $id): ?array
            {
                return null;
            }

            public function findByCategory(string $category): array
            {
                return [];
            }

            public function findActive(): array
            {
                return [];
            }

            public function search(string $query): array
            {
                return [];
            }

            public function paginate(int $page = 1, int $perPage = 50, array $filters = []): array
            {
                return [];
            }

            public function update(int $id, array $data): bool
            {
                return true;
            }

            public function delete(int $id): bool
            {
                return true;
            }

            public function getCredentials(int $supplierId): ?array
            {
                return null;
            }

            public function saveCredentials(int $supplierId, array $credentials): bool
            {
                return true;
            }

            public function getContacts(int $supplierId): array
            {
                return [];
            }

            public function addContact(int $supplierId, array $contact): ?int
            {
                return null;
            }

            public function deleteContact(int $contactId): bool
            {
                return true;
            }
        };
    }

    public function testDuplicateNummerRaceWordtGeretryd(): void
    {
        $repo = $this->supplierRepo(
            new DatabaseException('Database query mislukt', '23000', 1062),
            1
        );
        $service = new SupplierService($repo);
        $id = $service->createSupplier([
            'name' => 'Test Leverancier',
            'email' => 'info@leverancier.test',
        ]);
        self::assertSame(42, $id);
        self::assertSame(2, $repo->attempts);
        self::assertNotSame($repo->numbers[0], $repo->numbers[1]);
    }

    public function testNietDuplicateFoutWordtNietGeretryd(): void
    {
        $repo = $this->supplierRepo(
            new DatabaseException('Database query mislukt', '42S02', 1146),
            99
        );
        $service = new SupplierService($repo);
        try {
            $service->createSupplier([
                'name' => 'Test Leverancier',
                'email' => 'info@leverancier.test',
            ]);
            self::fail('niet-duplicate fout moet propageren');
        } catch (DatabaseException $e) {
            self::assertSame('42S02', $e->sqlState());
            self::assertSame(1, $repo->attempts);
        }
    }

    public function testAlleCatchPadenVangenDatabaseException(): void
    {
        // Guard tegen terugval naar dood catch (PDOException) op het
        // Database::execute-pad (GP-036).
        $root = dirname(__DIR__, 2);
        foreach (
            [
            'src/Controllers/CustomerController.php',
            'src/Controllers/InvoiceController.php',
            'src/Controllers/CustomerPortalController.php',
            'src/Services/SupplierService.php',
            'src/Services/WorkorderService.php',
            'src/Services/InvoiceService.php',
            ] as $file
        ) {
            $src = (string) file_get_contents($root . '/' . $file);
            self::assertStringContainsString(
                'catch (\\GaragePro\\Exceptions\\DatabaseException',
                $src,
                $file
            );
        }
    }

    // ── GP-053 ──────────────────────────────────────────────────────

    private function token(int $tv): string
    {
        return (new Auth())->generateToken([
            'user_id' => 1,
            'role' => 'admin',
            'email' => 'admin@test.local',
            'name' => 'Test Admin',
            'tv' => $tv,
        ]);
    }

    /** @param array<string, string> $headers */
    private function dispatch(string $method, string $path, array $headers = []): \GaragePro\Core\Response
    {
        $_SERVER['REQUEST_METHOD'] = $method;
        $_SERVER['REQUEST_URI'] = $path;
        $_GET = [];
        $query = parse_url($path, PHP_URL_QUERY);
        if (is_string($query)) {
            parse_str($query, $_GET);
        }
        unset($_SERVER['HTTP_AUTHORIZATION'], $_SERVER['HTTP_X_CRON_KEY']);
        foreach ($headers as $key => $value) {
            $_SERVER[$key] = $value;
        }
        $router = new Router();
        $router->post('/api/v1/automation/run', 'AutomationController@runAll');
        $router->delete('/api/v1/jobs/purge', 'JobWorkerController@purge');
        return $router->dispatch(new Request());
    }

    public function testIngetrokkenToken401OpCronPrefixen(): void
    {
        // Token met oude token_version (DB staat op 2): revocatie
        // geldt ook op automation/jobs, niet alleen via middleware.
        $headers = ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->token(1)];
        self::assertSame(
            401,
            $this->dispatch('POST', '/api/v1/automation/run', $headers)->getStatusCode()
        );
        self::assertSame(
            401,
            $this->dispatch('DELETE', '/api/v1/jobs/purge', $headers)->getStatusCode()
        );
        // Zonder token eveneens 401 op automation.
        self::assertSame(
            401,
            $this->dispatch('POST', '/api/v1/automation/run')->getStatusCode()
        );
    }

    public function testMustChange403OpCronPrefixen(): void
    {
        $this->db->exec('UPDATE users SET must_change_password = 1 WHERE id = 1');
        $_ENV['APP_ENV'] = 'production';
        $_ENV['DEMO_MODE'] = 'false';
        $headers = ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->token(2)];

        $automation = $this->dispatch('POST', '/api/v1/automation/run', $headers);
        self::assertSame(403, $automation->getStatusCode());
        self::assertSame(
            'PASSWORD_CHANGE_REQUIRED',
            $automation->getData()['error']['code'] ?? null
        );
        $purge = $this->dispatch('DELETE', '/api/v1/jobs/purge', $headers);
        self::assertSame(403, $purge->getStatusCode());
        self::assertSame(
            'PASSWORD_CHANGE_REQUIRED',
            $purge->getData()['error']['code'] ?? null
        );
    }

    public function testGeldigAdminTokenEnDevMustChangeBlijvenWerken(): void
    {
        // Geldig token, productie: auth passeert (422 = days-validatie
        // ná auth, bewijst dat de handler bereikt is).
        $_ENV['APP_ENV'] = 'production';
        $_ENV['DEMO_MODE'] = 'false';
        $headers = ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->token(2)];
        $status = $this->dispatch('DELETE', '/api/v1/jobs/purge?days=0', $headers)
            ->getStatusCode();
        self::assertSame(422, $status);

        // Must-change wordt in development niet afgedwongen.
        $this->db->exec('UPDATE users SET must_change_password = 1 WHERE id = 1');
        $_ENV['APP_ENV'] = 'development';
        $status = $this->dispatch('DELETE', '/api/v1/jobs/purge?days=0', $headers)
            ->getStatusCode();
        self::assertSame(422, $status);
    }

    public function testFouteCronKeyHoudtBestaandContract(): void
    {
        $headers = ['HTTP_X_CRON_KEY' => 'foute-key-voor-test'];
        self::assertSame(
            403,
            $this->dispatch('POST', '/api/v1/automation/run', $headers)->getStatusCode()
        );
        self::assertSame(
            401,
            $this->dispatch('DELETE', '/api/v1/jobs/purge', $headers)->getStatusCode()
        );
    }

    // ── GP-054 ──────────────────────────────────────────────────────

    public function testAppEnvFailClosedWhitelist(): void
    {
        // Onbekend/typefout/ontbrekend = productie-gedrag.
        foreach (
            [
            ['APP_ENV' => 'prod'],
            ['APP_ENV' => 'Production '],
            ['APP_ENV' => 'staging'],
            ['APP_ENV' => ''],
            [],
            ] as $env
        ) {
            $label = (string) json_encode($env);
            self::assertTrue(BootGuard::isProductionEnv($env), $label);
            self::assertTrue(BootGuard::isRealProduction($env), $label);
            self::assertTrue(BootGuard::demoCredentialBlocked($env, 'demo1234'), $label);
            self::assertTrue(BootGuard::passwordChangeRequired($env, true), $label);
        }
        self::assertTrue(BootGuard::isRealProduction(['APP_ENV' => 'production']));

        // Alleen development/testing schakelt guards uit.
        foreach (['development', 'Development', ' testing '] as $value) {
            $env = ['APP_ENV' => $value];
            self::assertFalse(BootGuard::isProductionEnv($env), $value);
            self::assertFalse(BootGuard::isRealProduction($env), $value);
            self::assertFalse(BootGuard::demoCredentialBlocked($env, 'demo1234'), $value);
            self::assertFalse(BootGuard::passwordChangeRequired($env, true), $value);
        }

        // Expliciete demo blijft demo, ook met onbekende APP_ENV.
        $demo = ['APP_ENV' => 'prod', 'DEMO_MODE' => 'true'];
        self::assertFalse(BootGuard::isRealProduction($demo));
        self::assertFalse(BootGuard::demoCredentialBlocked($demo, 'demo1234'));
    }

    public function testBootGuardFailClosedBijTypefout(): void
    {
        // Zwakke/ontbrekende secrets: geweigerd bij typefout-env,
        // toegestaan in development/testing.
        foreach (['prod', 'staging', ''] as $value) {
            try {
                BootGuard::assertProductionSecrets(['APP_ENV' => $value]);
                self::fail("APP_ENV='{$value}' zonder secrets moet falen");
            } catch (\RuntimeException $e) {
                self::assertStringContainsString('JWT_SECRET', $e->getMessage());
            }
        }
        BootGuard::assertProductionSecrets(['APP_ENV' => 'development']);
        BootGuard::assertProductionSecrets(['APP_ENV' => 'testing']);
        // Sterke secrets met typefout-env: boot mag door (guards aan).
        BootGuard::assertProductionSecrets([
            'APP_ENV' => 'prod',
            'JWT_SECRET' => str_repeat('a1', 32),
            'DB_PASSWORD' => str_repeat('b2', 16),
            'CRON_SECRET' => str_repeat('c3', 16),
            'ENCRYPTION_KEY' => base64_encode(str_repeat('k', 32)),
        ]);
        $this->addToAssertionCount(3);
    }
}
