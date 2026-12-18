<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Services\RefreshTokenService;
use PDO;
use PHPUnit\Framework\TestCase;

class RefreshTokenServiceTest extends TestCase
{
    private PDO $db;
    private RefreshTokenService $service;

    protected function setUp(): void
    {
        $this->db = new PDO('sqlite::memory:');
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->db->exec(
            'CREATE TABLE refresh_tokens (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                token_hash CHAR(64) NOT NULL UNIQUE,
                family_id VARCHAR(64) NOT NULL,
                expires_at DATETIME NOT NULL,
                revoked_at DATETIME NULL,
                replaced_by INTEGER NULL,
                user_agent VARCHAR(255) NULL,
                ip_address VARCHAR(45) NULL,
                created_at DATETIME NOT NULL
            )'
        );
        $this->service = new RefreshTokenService($this->db);
    }

    public function testIssueStoresOnlyHash(): void
    {
        $issued = $this->service->issue(1);
        $stmt = $this->db->query('SELECT * FROM refresh_tokens');
        self::assertNotFalse($stmt);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        self::assertIsArray($row);
        $this->assertSame(RefreshTokenService::hash($issued['token']), $row['token_hash']);
        $this->assertNotSame($issued['token'], $row['token_hash']);
        $this->assertNull($row['revoked_at']);
    }

    public function testRotationWorksAndOldTokenRevoked(): void
    {
        $issued = $this->service->issue(1);
        $rotated = $this->service->rotate($issued['token']);
        $this->assertSame('ok', $rotated['status']);
        $this->assertSame(1, $rotated['user_id'] ?? null);
        $this->assertNotSame($issued['token'], $rotated['token'] ?? null);
        $this->assertSame($issued['family_id'], $rotated['family_id'] ?? null);

        // Nieuwe token roteert opnieuw
        $again = $this->service->rotate($rotated['token'] ?? '');
        $this->assertSame('ok', $again['status']);
    }

    public function testReuseRevokesWholeFamily(): void
    {
        $issued = $this->service->issue(1);
        $rotated = $this->service->rotate($issued['token']);
        $this->assertSame('ok', $rotated['status']);

        // Oude (ingetrokken) token opnieuw aanbieden = diefstal-detectie
        $reuse = $this->service->rotate($issued['token']);
        $this->assertSame('reuse', $reuse['status']);

        // Ook de nieuwste token uit de family is nu dood
        $after = $this->service->rotate($rotated['token'] ?? '');
        $this->assertSame('reuse', $after['status']);

        $stmt = $this->db->query('SELECT COUNT(*) FROM refresh_tokens WHERE revoked_at IS NULL');
        self::assertNotFalse($stmt);
        $active = (int) $stmt->fetchColumn();
        $this->assertSame(0, $active);
    }

    public function testExpiredTokenRejected(): void
    {
        $issued = $this->service->issue(1);
        $this->db->exec("UPDATE refresh_tokens SET expires_at = '2000-01-01 00:00:00'");
        $result = $this->service->rotate($issued['token']);
        $this->assertSame('expired', $result['status']);
    }

    public function testUnknownTokenInvalid(): void
    {
        $this->assertSame('invalid', $this->service->rotate('bestaat-niet')['status']);
        $this->assertSame('invalid', $this->service->rotate('')['status']);
    }

    public function testLogoutRevokesFamily(): void
    {
        $issued = $this->service->issue(1);
        $rotated = $this->service->rotate($issued['token']);
        $this->assertTrue($this->service->revokeByToken($rotated['token'] ?? ''));
        $this->assertSame('reuse', $this->service->rotate($rotated['token'] ?? '')['status']);
        // Idempotent / onbekend
        $this->assertFalse($this->service->revokeByToken('onbekend'));
    }

    public function testFamiliesAreIndependent(): void
    {
        $a = $this->service->issue(1);
        $b = $this->service->issue(1);
        $this->service->revokeByToken($a['token']);
        $this->assertSame('ok', $this->service->rotate($b['token'])['status']);
    }
}
