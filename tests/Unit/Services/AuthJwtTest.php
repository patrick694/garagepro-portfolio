<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit\Services;

use GaragePro\Core\Auth;
use PHPUnit\Framework\TestCase;

/**
 * JWT-auth: staff- en portaal-tokens moeten strikt gescheiden blijven
 * (aud-claim), verlopen of gemanipuleerde tokens worden geweigerd.
 * Eerder alleen via broncode-checks gedekt, niet gedragsmatig.
 */
class AuthJwtTest extends TestCase
{
    public function testStaffTokenRoundtripClaims(): void
    {
        $auth = new Auth();
        $token = $auth->generateToken(['user_id' => 7, 'role' => 'monteur'], 3600);
        $payload = $auth->verifyToken($token);

        self::assertNotNull($payload);
        self::assertSame(7, $payload['user_id']);
        self::assertSame('monteur', $payload['role']);
        self::assertSame('garagepro', $payload['iss']);
        self::assertSame('garagepro-staff', $payload['aud']);
        self::assertSame(3600, $payload['exp'] - $payload['iat']);
        self::assertNotEmpty($payload['jti']);

        // Elke token een eigen jti (replay/herkenning per token).
        $other = $auth->verifyToken($auth->generateToken(['user_id' => 7], 3600));
        self::assertNotSame($payload['jti'], $other['jti'] ?? null);
    }

    public function testPortalTokenGetsPortalAudience(): void
    {
        $auth = new Auth();
        $payload = $auth->verifyToken(
            $auth->generateToken(['customer_id' => 3, 'portal' => true], 3600)
        );
        self::assertSame('garagepro-portal', $payload['aud'] ?? null);
    }

    public function testTamperedAndGarbageTokensRejected(): void
    {
        $auth = new Auth();
        $token = $auth->generateToken(['user_id' => 7, 'role' => 'monteur'], 3600);
        [$head, $body, $sig] = explode('.', $token);

        // Payload vervangen (rol-escalatie) zonder geldige handtekening.
        $forged = json_decode((string) base64_decode(strtr($body, '-_', '+/')), true);
        $forged['role'] = 'admin';
        $forgedBody = rtrim(strtr(base64_encode((string) json_encode($forged)), '+/', '-_'), '=');
        self::assertNull($auth->verifyToken("{$head}.{$forgedBody}.{$sig}"));

        // Handtekening verminkt en pure rommel.
        self::assertNull($auth->verifyToken("{$head}.{$body}." . strrev($sig)));
        self::assertNull($auth->verifyToken('geen.token.hier'));
        self::assertNull($auth->verifyToken(''));
    }

    public function testForeignIssuerOrAudienceRejected(): void
    {
        // Correct ondertekend met hetzelfde secret, maar niet door
        // GaragePro uitgegeven (iss/aud): moet geweigerd worden.
        // iss/aud werden eerder alleen gezet, nooit gecontroleerd.
        $secret = (string) \GaragePro\Config\Config::getInstance()
            ->get('jwt.secret');
        $base = ['user_id' => 7, 'iat' => time(), 'exp' => time() + 3600];
        $auth = new Auth();

        $foreign = \Firebase\JWT\JWT::encode(
            $base + ['iss' => 'andere-app', 'aud' => 'garagepro-staff'],
            $secret,
            'HS256'
        );
        self::assertNull($auth->verifyToken($foreign));

        $wrongAud = \Firebase\JWT\JWT::encode(
            $base + ['iss' => 'garagepro', 'aud' => 'andere-app'],
            $secret,
            'HS256'
        );
        self::assertNull($auth->verifyToken($wrongAud));

        $noClaims = \Firebase\JWT\JWT::encode($base, $secret, 'HS256');
        self::assertNull($auth->verifyToken($noClaims));
    }

    public function testExpiredTokenAndRefreshGuards(): void
    {
        $auth = new Auth();
        $expired = $auth->generateToken(['user_id' => 7], -60);
        self::assertNull($auth->verifyToken($expired));
        self::assertNull($auth->refreshToken($expired));

        // Token zonder user_id kan nooit ververst worden (geen DB nodig).
        $noUser = $auth->generateToken(['customer_id' => 3, 'portal' => true], 3600);
        self::assertNull($auth->refreshToken($noUser));
        self::assertNull($auth->refreshToken('rommel'));

        // API-keys: alleen de hash wordt bewaard, deterministisch.
        $key = $auth->generateApiKey();
        self::assertSame(64, strlen($key));
        self::assertSame(hash('sha256', $key), $auth->hashApiKey($key));
        self::assertNotSame($key, $auth->generateApiKey());
    }
}
