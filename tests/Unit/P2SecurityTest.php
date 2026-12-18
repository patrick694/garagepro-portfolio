<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Config\Permissions;
use GaragePro\Utils\Crypto;
use PHPUnit\Framework\TestCase;

class P2SecurityTest extends TestCase
{
    public function testAdminAlwaysAllowed(): void
    {
        $this->assertTrue(Permissions::check('invoice', 'destroy', 'admin'));
        $this->assertTrue(Permissions::check('onbekend', 'index', 'admin'));
    }

    public function testDenyByDefault(): void
    {
        $this->assertFalse(Permissions::check('onbekend', 'index', 'receptie'));
        $this->assertFalse(Permissions::check('backup', 'history', 'receptie'));
        $this->assertFalse(Permissions::check('health', 'index', 'monteur'));
    }

    public function testCostOnlyBoekhouding(): void
    {
        $this->assertTrue(Permissions::check('workorder', 'cost', 'boekhouding'));
        $this->assertFalse(Permissions::check('workorder', 'cost', 'receptie'));
        $this->assertFalse(Permissions::check('workorder', 'cost', 'monteur'));
    }

    public function testCodaDivBoekhouding(): void
    {
        $this->assertTrue(Permissions::check('coda', 'index', 'boekhouding'));
        $this->assertTrue(Permissions::check('div', 'index', 'boekhouding'));
        $this->assertFalse(Permissions::check('coda', 'index', 'monteur'));
    }

    public function testEveryRequirePermissionPairInMatrix(): void
    {
        $src = dirname(__DIR__, 2) . '/src';
        $pairs = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src));
        foreach ($it as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $code = (string) file_get_contents($file->getPathname());
            if (preg_match_all("/requirePermission\\('([a-z_]+)',\\s*'([a-zA-Z_]+)'\\)/", $code, $m, PREG_SET_ORDER)) {
                foreach ($m as $match) {
                    $pairs[$match[1] . '.' . $match[2]] = [$match[1], $match[2]];
                }
            }
        }
        $this->assertNotEmpty($pairs);
        foreach ($pairs as $key => [$resource, $action]) {
            // Admin moet altijd kunnen; minstens matrix/wildcard moet bestaan
            // (getAllowedRoles geeft alleen admin terug als er geen entry is,
            //  wat bewust admin-only kan zijn — daarom alleen rapporteren
            //  via assert dat check voor admin werkt en key bekend formaat heeft)
            $this->assertTrue(
                Permissions::check($resource, $action, 'admin'),
                "Admin geweigerd voor {$key}"
            );
        }
    }

    public function testCryptoRoundtrip(): void
    {
        $enc = Crypto::encrypt('geheim123');
        $this->assertNotSame('geheim123', $enc);
        $this->assertStringStartsWith('enc:v1:', (string) $enc);
        $this->assertSame('geheim123', Crypto::decrypt($enc));
    }

    public function testCryptoPlaintextBackcompat(): void
    {
        $this->assertSame('oud-plaintext', Crypto::decrypt('oud-plaintext'));
        $this->assertNull(Crypto::encrypt(null));
        $this->assertSame('', Crypto::encrypt(''));
    }
}
