<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Controllers\AuthController;
use GaragePro\Controllers\CustomerPortalAdminController;
use GaragePro\Controllers\CustomerPortalAuthController;
use GaragePro\Controllers\CustomerPortalController;
use GaragePro\Core\Request;
use GaragePro\Core\Response;
use PHPUnit\Framework\TestCase;

/**
 * Strict unknown-fields op auth- en portaal-endpoints: een onbekend
 * payload-veld geeft 422 (met de veldnaam in de melding) in plaats van
 * stil genegeerd te worden. Payloads met alleen bekende velden — exact
 * wat frontend/js/auth.js en frontend/portaal/portaal.js sturen — mogen
 * nooit op de unknown-fields-controle stranden.
 *
 * De positieve gevallen draaien zonder database (zoals in CI): ze mogen
 * dus op een DB-fout of validatie uitlopen, maar niet op
 * "Onbekende velden". Endpoints die zonder DB deterministisch zijn
 * (login zonder velden, logout) worden op hun echte status getest.
 */
class AuthPortalStrictFieldsTest extends TestCase
{
    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $authContext
     */
    private function request(array $payload, array $authContext = []): Request
    {
        $request = new Request();
        $body = new \ReflectionProperty(Request::class, 'body');
        $body->setValue($request, json_encode($payload));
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

    /** @return array<string, mixed> */
    private function portalContext(): array
    {
        return ['portal' => true, 'portal_account_id' => 1, 'customer_id' => 1];
    }

    private function message(Response $response): string
    {
        $data = $response->getData();
        if (is_array($data) && isset($data['error']) && is_array($data['error'])) {
            return (string) ($data['error']['message'] ?? '');
        }
        return '';
    }

    private function assertUnknownFieldRejected(Response $response, string $endpoint): void
    {
        self::assertSame(422, $response->getStatusCode(), $endpoint);
        self::assertStringContainsString('Onbekende velden: onbekend_veld', $this->message($response), $endpoint);
    }

    private function assertKnownFieldsAccepted(Response $response, string $endpoint): void
    {
        self::assertStringNotContainsString('Onbekende velden', $this->message($response), $endpoint);
    }

    public function testAuthLoginStrict(): void
    {
        $unknown = (new AuthController($this->request([
            'email' => 'admin@garagepro.local',
            'password' => 'demo1234',
            'onbekend_veld' => true,
        ])))->login();
        $this->assertUnknownFieldRejected($unknown, 'POST /auth/login');

        // Zonder velden: gewone validatie (422), geen unknown-fields-fout.
        $empty = (new AuthController($this->request([])))->login();
        self::assertSame(422, $empty->getStatusCode(), 'POST /auth/login leeg');

        $known = (new AuthController($this->request([
            'email' => 'admin@garagepro.local',
            'password' => 'demo1234',
        ])))->login();
        $this->assertKnownFieldsAccepted($known, 'POST /auth/login bekend');
    }

    public function testAuthRegisterStrict(): void
    {
        $unknown = (new AuthController($this->request([
            'email' => 'nieuw@garagepro.local',
            'password' => 'Wachtwoord1',
            'name' => 'Nieuw',
            'role' => 'monteur',
            'onbekend_veld' => true,
        ], $this->adminContext())))->register();
        $this->assertUnknownFieldRejected($unknown, 'POST /auth/register');

        $known = (new AuthController($this->request([
            'email' => 'nieuw@garagepro.local',
            'password' => 'Wachtwoord1',
            'name' => 'Nieuw',
            'role' => 'monteur',
        ], $this->adminContext())))->register();
        $this->assertKnownFieldsAccepted($known, 'POST /auth/register bekend');
    }

    public function testAuthRefreshAndLogoutStrict(): void
    {
        $unknownRefresh = (new AuthController($this->request([
            'refresh_token' => 'token',
            'onbekend_veld' => true,
        ])))->refresh();
        $this->assertUnknownFieldRejected($unknownRefresh, 'POST /auth/refresh');

        $knownRefresh = (new AuthController($this->request([
            'refresh_token' => 'token',
        ])))->refresh();
        $this->assertKnownFieldsAccepted($knownRefresh, 'POST /auth/refresh bekend');

        $unknownLogout = (new AuthController($this->request([
            'refresh_token' => 'token',
            'onbekend_veld' => true,
        ])))->logout();
        $this->assertUnknownFieldRejected($unknownLogout, 'POST /auth/logout');

        // Logout zonder body en met alleen refresh_token blijft werken.
        $emptyLogout = (new AuthController($this->request([])))->logout();
        self::assertSame(200, $emptyLogout->getStatusCode(), 'POST /auth/logout leeg');
        $knownLogout = (new AuthController($this->request([
            'refresh_token' => 'token',
        ])))->logout();
        self::assertSame(200, $knownLogout->getStatusCode(), 'POST /auth/logout bekend');
    }

    public function testPortalAuthStrict(): void
    {
        $login = new CustomerPortalAuthController($this->request([
            'email' => 'klant@example.be',
            'password' => 'wachtwoord',
            'onbekend_veld' => true,
        ]));
        $this->assertUnknownFieldRejected($login->login(), 'POST /portal/auth/login');

        $loginKnown = new CustomerPortalAuthController($this->request([
            'email' => 'klant@example.be',
            'password' => 'wachtwoord',
        ]));
        $this->assertKnownFieldsAccepted($loginKnown->login(), 'POST /portal/auth/login bekend');

        $activate = new CustomerPortalAuthController($this->request([
            'token' => 'token',
            'password' => 'wachtwoord1',
            'onbekend_veld' => true,
        ]));
        $this->assertUnknownFieldRejected($activate->activate(), 'POST /portal/auth/activate');

        $activateKnown = new CustomerPortalAuthController($this->request([
            'token' => 'token',
            'password' => 'wachtwoord1',
        ]));
        $this->assertKnownFieldsAccepted($activateKnown->activate(), 'POST /portal/auth/activate bekend');

        $forgot = new CustomerPortalAuthController($this->request([
            'email' => 'klant@example.be',
            'onbekend_veld' => true,
        ]));
        $this->assertUnknownFieldRejected($forgot->forgotPassword(), 'POST /portal/auth/forgot-password');

        $forgotKnown = new CustomerPortalAuthController($this->request([
            'email' => 'klant@example.be',
        ]));
        $this->assertKnownFieldsAccepted($forgotKnown->forgotPassword(), 'POST /portal/auth/forgot-password bekend');

        $reset = new CustomerPortalAuthController($this->request([
            'token' => 'token',
            'password' => 'wachtwoord1',
            'onbekend_veld' => true,
        ]));
        $this->assertUnknownFieldRejected($reset->resetPassword(), 'POST /portal/auth/reset-password');

        $resetKnown = new CustomerPortalAuthController($this->request([
            'token' => 'token',
            'password' => 'wachtwoord1',
        ]));
        $this->assertKnownFieldsAccepted($resetKnown->resetPassword(), 'POST /portal/auth/reset-password bekend');
    }

    public function testPortalSignAndChangePasswordStrict(): void
    {
        $sign = new CustomerPortalController($this->request([
            'signature_data' => 'data:image/png;base64,abc',
            'signer_name' => 'Klant',
            'onbekend_veld' => true,
        ], $this->portalContext()));
        $this->assertUnknownFieldRejected($sign->signQuote(1), 'POST /portal/quotes/{id}/sign');

        $signKnown = new CustomerPortalController($this->request([
            'signature_data' => 'data:image/png;base64,abc',
            'signer_name' => 'Klant',
        ], $this->portalContext()));
        $this->assertKnownFieldsAccepted($signKnown->signQuote(1), 'POST /portal/quotes/{id}/sign bekend');

        $change = new CustomerPortalController($this->request([
            'current_password' => 'oudwachtwoord',
            'new_password' => 'nieuwwachtwoord',
            'onbekend_veld' => true,
        ], $this->portalContext()));
        $this->assertUnknownFieldRejected($change->changePassword(), 'POST /portal/change-password');

        $changeKnown = new CustomerPortalController($this->request([
            'current_password' => 'oudwachtwoord',
            'new_password' => 'nieuwwachtwoord',
        ], $this->portalContext()));
        $this->assertKnownFieldsAccepted($changeKnown->changePassword(), 'POST /portal/change-password bekend');
    }

    public function testPortalAdminStrict(): void
    {
        $invite = new CustomerPortalAdminController($this->request([
            'customer_id' => 1,
            'email' => 'klant@example.be',
            'onbekend_veld' => true,
        ], $this->adminContext()));
        $this->assertUnknownFieldRejected($invite->invite(), 'POST /portal-admin/invite');

        $inviteKnown = new CustomerPortalAdminController($this->request([
            'customer_id' => 1,
            'email' => 'klant@example.be',
        ], $this->adminContext()));
        $this->assertKnownFieldsAccepted($inviteKnown->invite(), 'POST /portal-admin/invite bekend');

        // request-signature neemt geen body-velden.
        $signature = new CustomerPortalAdminController($this->request([
            'onbekend_veld' => true,
        ], $this->adminContext()));
        $this->assertUnknownFieldRejected(
            $signature->requestSignature(1),
            'POST /portal-admin/request-signature/{invoiceId}'
        );

        $signatureKnown = new CustomerPortalAdminController($this->request([], $this->adminContext()));
        $this->assertKnownFieldsAccepted(
            $signatureKnown->requestSignature(1),
            'POST /portal-admin/request-signature/{invoiceId} leeg'
        );

        $visibility = new CustomerPortalAdminController($this->request([
            'visible' => true,
            'onbekend_veld' => true,
        ], $this->adminContext()));
        $this->assertUnknownFieldRejected($visibility->toggleVisibility(1), 'PATCH /portal-admin/invoices/{id}/visibility');

        $visibilityKnown = new CustomerPortalAdminController($this->request([
            'visible' => true,
        ], $this->adminContext()));
        $this->assertKnownFieldsAccepted(
            $visibilityKnown->toggleVisibility(1),
            'PATCH /portal-admin/invoices/{id}/visibility bekend'
        );
    }
}
