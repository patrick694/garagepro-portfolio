<?php

declare(strict_types=1);

namespace GaragePro\Services;

use GaragePro\Core\Database;
use GaragePro\Utils\Crypto;

/**
 * SepayService - WECR (Wireless Electronic Cash Register) integratie
 *
 * Sepay betaalterminal koppeling via SOAP WECR protocol v2.0
 * Endpoint: https://wecr.sepay.nl/wecr.asmx
 *
 * Functies:
 * - StartTransaction: Stuur bedrag naar terminal
 * - GetTransactionStatus: Check status van transactie
 * - CancelTransaction: Annuleer pending transactie
 * - RSA key pair generatie voor signature
 */
class SepayService
{
    /** @var string[] */
    public const SETTINGS_FIELDS = [
        'login', 'terminal_id', 'is_active', 'sandbox', 'auto_mark_paid',
        'private_key', 'public_cert',
    ];

    // WECR endpoint
    private const WECR_URL = 'https://wecr.sepay.nl/wecr.asmx';
    private const WECR_NAMESPACE = 'https://wecr.sepay.nl/WECR';
    private const PROTOCOL_VERSION = '2';

    // SEPAY public certificate for verifying responses
    private const SEPAY_PUBLIC_CERT = '-----BEGIN CERTIFICATE-----
MIIDdDCCAlygAwIBAgIBATANBgkqhkiG9w0BAQsFADB0MQswCQYDVQQGEwJOTDEL
MAkGA1UECBMCWkgxDjAMBgNVBAoTBVNFUEFZMQswCQYDVQQLEwJJVDEfMB0GA1UE
AxMWd2Vjci5zZXJ2aWNlcy5zZXBheS5ubDEaMBgGCSqGSIb3DQEJARYLaXRAc2Vw
YXkubmwwIBcNMjAwMTA4MDgyMjAwWhgPMjA1MDAxMDgwODIyMDBaMHQxCzAJBgNV
BAYTAk5MMQswCQYDVQQIEwJaSDEOMAwGA1UEChMFU0VQQVkxCzAJBgNVBAsTAklU
MR8wHQYDVQQDExZ3ZWNyLnNlcnZpY2VzLnNlcGF5Lm5sMRowGAYJKoZIhvcNAQkB
FgtpdEBzZXBheS5ubDCCASIwDQYJKoZIhvcNAQEBBQADggEPADCCAQoCggEBAOaK
wct1tB4nfTYfIppFAYUmb+kfvNzvmmd2Woui+YajYlHVWhLeTXl2H/DEUuY1/4VT
ku1UTsOi0uzjTJJYryqdKqkPCtvThsOUQ0JNjbbXZM5kEdcddeJMvULnSS/4dWVF
/lsv0vn2uxNysuprq7VEXmCSENOWMtg5r8D20PeAYEh/U+VavZ5FaNjIEqlKyjYt
kGsI2ABgUSJnrlZhDRq5Cb9AVgjRzu42JvTkaky9sjHP1569IqOiThlu6xEfACzg
ZaYnsIRh6ajXghzpBzbiXqVGhjvXUQbaZ+FV4JwQVsxfTokYl1E8MWVfAYWbO0FF
OYCUQR1AilacXTOl6JcCAwEAAaMPMA0wCwYDVR0PBAQDAgeAMA0GCSqGSIb3DQEB
CwUAA4IBAQAVXH65ARMMkBLrHQ1UjuWkuAXSI2pulqEe/L9U00f01ExlbAonxQg2
NJCJSd98jQZsD9mYBBQc5XfcC2y/nW81zDxyPkpd7vzN3JK02WP+MVgZI2wwH7h+
Nn454/JM8hI7Eye3aQWHMqWVD0bRJFz0vy8ELahxYfWzVg3DbdxAkhx++XasC/e5
sSmwDVag1KHt5qN4dH0MKLf8DnzldvIJuUREQpxmuIHyYlB/+4+CMraE5KZQqnEe
Jm+9FrcK8HMl7Bt7U3rAk68IhE4+mdlsI9+wHBEHksqsPqcjb0tTnIzBujPCcYCJ
CiomXPrKbr6nkxHM1EMuP47kCBf/LsQP
-----END CERTIFICATE-----';

    // ── Settings ──────────────────────────────────────────────────────

    public function getSettings(): array
    {
        $settings = Database::fetchOne("SELECT * FROM sepay_settings WHERE id = 1");
        if (!$settings) {
            return [
                'login' => '',
                'terminal_id' => '',
                'has_keys' => false,
                'is_active' => 0,
                'sandbox' => 0,
                'auto_mark_paid' => 1,
            ];
        }
        return [
            'login' => $settings['login'],
            'terminal_id' => $settings['terminal_id'],
            'has_keys' => !empty($settings['private_key']) && !empty($settings['public_cert']),
            'is_active' => (int) $settings['is_active'],
            'sandbox' => (int) $settings['sandbox'],
            'auto_mark_paid' => (int) $settings['auto_mark_paid'],
            'public_cert' => $settings['public_cert'] ?: null,
        ];
    }

    public function updateSettings(array $data): array
    {
        \GaragePro\Config\DemoMode::assertNotDemo('Sepay');
        $fields = [];
        $params = [];

        // private_key/public_cert lopen via de versleutelde tak hieronder.
        $allowed = array_diff(self::SETTINGS_FIELDS, ['private_key', 'public_cert']);
        foreach ($allowed as $field) {
            if (array_key_exists($field, $data)) {
                $fields[] = "{$field} = ?";
                $params[] = $data[$field];
            }
        }

        // Allow setting keys directly
        if (isset($data['private_key'])) {
            $fields[] = "private_key = ?";
            $params[] = Crypto::encrypt((string) $data['private_key']);
        }
        if (isset($data['public_cert'])) {
            $fields[] = "public_cert = ?";
            $params[] = $data['public_cert'];
        }

        if (empty($fields)) {
            return $this->getSettings();
        }

        $sql = "UPDATE sepay_settings SET " . implode(', ', $fields) . " WHERE id = 1";
        Database::execute($sql, $params);

        return $this->getSettings();
    }

    // ── RSA Key Pair Generation ───────────────────────────────────────

    /**
     * Generate RSA 2048-bit key pair for WECR signature
     * The public cert needs to be sent to SEPAY for registration
     */
    public function generateKeyPair(): array
    {
        \GaragePro\Config\DemoMode::assertNotDemo('Sepay');
        $config = [
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
            'digest_alg' => 'sha256',
        ];

        $res = openssl_pkey_new($config);
        if (!$res) {
            throw new \RuntimeException('Kon RSA sleutelpaar niet genereren: ' . openssl_error_string());
        }

        // Export private key
        $privateKey = '';
        openssl_pkey_export($res, $privateKey);

        // Generate self-signed certificate (30 year validity)
        $dn = [
            'countryName' => 'BE',
            'stateOrProvinceName' => 'Oost-Vlaanderen',
            'organizationName' => 'GaragePro Demo BV',
            'organizationalUnitName' => 'GaragePro',
            'commonName' => 'garagepro.garagepro.local',
            'emailAddress' => 'info@garagepro.local',
        ];

        $csr = openssl_csr_new($dn, $res);
        if (!$csr instanceof \OpenSSLCertificateSigningRequest) {
            throw new \RuntimeException('CSR genereren mislukt');
        }
        $cert = openssl_csr_sign($csr, null, $res, 365 * 30); // 30 years
        if ($cert === false) {
            throw new \RuntimeException('Certificaat ondertekenen mislukt');
        }

        $publicCert = '';
        openssl_x509_export($cert, $publicCert);

        // Save to database
        $this->updateSettings([
            'private_key' => $privateKey,
            'public_cert' => $publicCert,
        ]);

        $this->logRequest('GENERATE_KEYS', 'local', null, 'Key pair generated successfully', 200);

        return [
            'success' => true,
            'public_cert' => $publicCert,
            'message' => 'Sleutelpaar gegenereerd. Stuur het publiek certificaat naar SEPAY (it@sepay.nl) om WECR te activeren.',
        ];
    }

    // ── Create Signature ──────────────────────────────────────────────

    /**
     * Create SHA-256/RSA signature from concatenated fields
     * All fields are joined with semicolons, then signed with private key
     */
    private function createSignature(array $fields): string
    {
        $settings = $this->getFullSettings();
        if (empty($settings['private_key'])) {
            throw new \RuntimeException('Geen privésleutel geconfigureerd. Genereer eerst een sleutelpaar.');
        }

        $stringToSign = implode(';', $fields);

        $privateKey = openssl_pkey_get_private(Crypto::decrypt($settings['private_key']) ?? '');
        if (!$privateKey) {
            throw new \RuntimeException('Ongeldige privésleutel: ' . openssl_error_string());
        }

        $signature = '';
        $success = openssl_sign($stringToSign, $signature, $privateKey, OPENSSL_ALGO_SHA256);

        if (!$success) {
            throw new \RuntimeException('Signature generatie mislukt: ' . openssl_error_string());
        }

        return base64_encode($signature);
    }

    /**
     * Verify SEPAY response signature
     */
    public function verifySignature(array $fields, string $signature): bool
    {
        $stringToVerify = implode(';', $fields);
        $pubKey = openssl_pkey_get_public(self::SEPAY_PUBLIC_CERT);
        if (!$pubKey || $signature === '') {
            // Fail-closed: niet kunnen verifiëren = ongeldig.
            $this->logRequest('VERIFY_SIGNATURE', 'local', null, 'Could not load SEPAY public cert', 0);
            return false;
        }

        $result = openssl_verify($stringToVerify, base64_decode($signature), $pubKey, OPENSSL_ALGO_SHA256);
        return $result === 1;
    }

    // ── StartTransaction ──────────────────────────────────────────────

    /**
     * Start a payment transaction on the terminal
     */
    public function startTransaction(float $amount, ?string $factuurId = null, ?int $werkorderId = null, ?string $merchantRef = null): array
    {
        \GaragePro\Config\DemoMode::assertNotDemo('Sepay');
        $settings = $this->getFullSettings();
        $this->validateSettings($settings);

        if ($amount <= 0) {
            throw new \RuntimeException('Bedrag moet groter zijn dan 0');
        }

        // Generate unique transaction reference
        $transactionRef = 'GP-' . date('YmdHis') . '-' . bin2hex(random_bytes(4));

        // Truncate merchantRef to 12 chars as per spec
        if ($merchantRef) {
            $merchantRef = substr($merchantRef, 0, 12);
        }

        // Format amount as #0.00
        $formattedAmount = number_format($amount, 2, '.', '');

        // Build signature fields (order matters!)
        // key_index;version;login;sid;transactionref;merchantref;amount
        $signatureFields = [
            0,                          // key_index
            self::PROTOCOL_VERSION,     // version
            $settings['login'],         // login
            $settings['terminal_id'],   // sid
            $transactionRef,            // transactionref
            $merchantRef ?? '',         // merchantref
            $formattedAmount,           // amount
        ];

        $signature = $this->createSignature($signatureFields);

        // Build SOAP envelope
        $soapBody = $this->buildSoapEnvelope('StartTransaction', [
            'key_index' => 0,
            'version' => self::PROTOCOL_VERSION,
            'login' => $settings['login'],
            'sid' => $settings['terminal_id'],
            'transactionref' => $transactionRef,
            'merchantref' => $merchantRef ?? '',
            'amount' => $formattedAmount,
            'signature' => $signature,
        ]);

        // Store transaction in DB
        Database::execute("
            INSERT INTO sepay_transactions (factuur_id, werkorder_id, transaction_ref, merchant_ref, amount, status, request_data)
            VALUES (?, ?, ?, ?, ?, 'pending', ?)
        ", [
            $factuurId,
            $werkorderId,
            $transactionRef,
            $merchantRef,
            $amount,
            json_encode(['action' => 'StartTransaction', 'amount' => $formattedAmount]),
        ]);
        $txId = Database::lastInsertId();

        // Send SOAP request
        try {
            $response = $this->soapRequest('StartTransaction', $soapBody);
            $result = $this->parseStartTransactionResponse($response);

            // Update transaction with response
            $status = ($result['status'] === '0') ? 'processing' : 'failed';
            Database::execute("
                UPDATE sepay_transactions 
                SET status = ?, sepay_status = ?, terminal_ip = ?, terminal_port = ?, 
                    message = ?, response_data = ?, updated_at = NOW()
                WHERE id = ?
            ", [
                $status,
                ($result['status'] ?? '') !== '' ? (int) $result['status'] : null,
                ($result['terminalip'] ?? '') !== '' ? $result['terminalip'] : null,
                ($result['terminalport'] ?? '') !== '' ? (int) $result['terminalport'] : null,
                ($result['message'] ?? '') !== '' ? $result['message'] : null,
                json_encode($result),
                $txId,
            ]);

            $this->logRequest('StartTransaction', self::WECR_URL, $soapBody, json_encode($result), $result['status'] === '0' ? 200 : 400);

            return [
                'success' => $result['status'] === '0',
                'transaction_id' => (int) $txId,
                'transaction_ref' => $transactionRef,
                'status' => $status,
                'sepay_status' => (int) $result['status'],
                'message' => $result['message'] ?? $this->getStatusMessage((int) $result['status']),
                'terminal_ip' => $result['terminalip'] ?? null,
                'terminal_port' => $result['terminalport'] ?? null,
            ];
        } catch (\Exception $e) {
            // Update transaction as failed
            Database::execute("
                UPDATE sepay_transactions SET status = 'failed', message = ?, updated_at = NOW() WHERE id = ?
            ", [$e->getMessage(), $txId]);

            $this->logRequest('StartTransaction', self::WECR_URL, $soapBody, $e->getMessage(), 500);

            throw $e;
        }
    }

    // ── GetTransactionStatus ──────────────────────────────────────────

    /**
     * Check the status of a transaction
     */
    public function getTransactionStatus(string $transactionRef): array
    {
        $settings = $this->getFullSettings();
        $this->validateSettings($settings);

        // Build signature fields
        $signatureFields = [
            0,
            self::PROTOCOL_VERSION,
            $settings['login'],
            $settings['terminal_id'],
            $transactionRef,
        ];

        $signature = $this->createSignature($signatureFields);

        $soapBody = $this->buildSoapEnvelope('GetTransactionStatus', [
            'key_index' => 0,
            'version' => self::PROTOCOL_VERSION,
            'login' => $settings['login'],
            'sid' => $settings['terminal_id'],
            'transactionref' => $transactionRef,
            'signature' => $signature,
        ]);

        $response = $this->soapRequest('GetTransactionStatus', $soapBody);
        $result = $this->parseGetTransactionStatusResponse($response);

        // Map to internal status
        $internalStatus = $this->mapToInternalStatus($result);

        // Update transaction in DB
        Database::execute("
            UPDATE sepay_transactions 
            SET status = ?, sepay_status = ?, transaction_error = ?, transaction_result = ?,
                brand = ?, ticket = ?, message = ?, response_data = ?,
                transaction_time = ?, updated_at = NOW()
            WHERE transaction_ref = ?
        ", [
            $internalStatus,
            ($result['status'] ?? '') !== '' ? (int) $result['status'] : null,
            ($result['transactionerror'] ?? '') !== '' ? (int) $result['transactionerror'] : null,
            ($result['transactionresult'] ?? '') !== '' ? (int) $result['transactionresult'] : null,
            ($result['brand'] ?? '') !== '' ? $result['brand'] : null,
            ($result['ticket'] ?? '') !== '' ? $result['ticket'] : null,
            ($result['message'] ?? '') !== '' ? $result['message'] : null,
            json_encode($result),
            !empty($result['transactiontime']) ? $result['transactiontime'] : null,
            $transactionRef,
        ]);

        $this->logRequest('GetTransactionStatus', self::WECR_URL, $soapBody, json_encode($result), 200);

        // Bedrag-binding: een completed-status met ander bedrag dan
        // gestart markeert niets betaald (en wordt gelogd).
        $storedTx = Database::fetchOne(
            'SELECT amount FROM sepay_transactions WHERE transaction_ref = ?',
            [$transactionRef]
        );
        $amountOk = $storedTx !== null
            && (!isset($result['amount']) || $result['amount'] === ''
                || self::amountMatches((float) $storedTx['amount'], $result['amount']));
        if ($internalStatus === 'completed' && !$amountOk) {
            $this->logRequest('AMOUNT_MISMATCH', 'local', $transactionRef, json_encode($result), 0);
        }
        if ($internalStatus === 'completed' && $amountOk && $settings['auto_mark_paid']) {
            $this->autoMarkPaid($transactionRef);
        }

        return [
            'success' => true,
            'transaction_ref' => $transactionRef,
            'status' => $internalStatus,
            'sepay_status' => (int) ($result['status'] ?? 99),
            'amount' => $result['amount'] ?? null,
            'brand' => $result['brand'] ?? null,
            'ticket' => $result['ticket'] ?? null,
            'transaction_time' => $result['transactiontime'] ?? null,
            'transaction_error' => isset($result['transactionerror']) ? (int) $result['transactionerror'] : null,
            'transaction_result' => isset($result['transactionresult']) ? (int) $result['transactionresult'] : null,
            'message' => $result['message'] ?? $this->getStatusMessage((int) ($result['status'] ?? 99)),
            'error_description' => isset($result['transactionerror']) ? $this->getErrorDescription((int) $result['transactionerror']) : null,
        ];
    }

    // ── CancelTransaction ─────────────────────────────────────────────

    /**
     * Cancel a pending transaction before terminal picks it up
     */
    public function cancelTransaction(string $transactionRef, bool $force = false): array
    {
        \GaragePro\Config\DemoMode::assertNotDemo('Sepay');
        $settings = $this->getFullSettings();
        $this->validateSettings($settings);

        $signatureFields = [
            0,
            self::PROTOCOL_VERSION,
            $settings['login'],
            $settings['terminal_id'],
            $transactionRef,
        ];

        // In v2, force is included in signature
        $signatureFields[] = $force ? 'True' : 'False';

        $signature = $this->createSignature($signatureFields);

        $soapBodyFields = [
            'key_index' => 0,
            'version' => self::PROTOCOL_VERSION,
            'login' => $settings['login'],
            'sid' => $settings['terminal_id'],
            'transactionref' => $transactionRef,
            'signature' => $signature,
        ];

        $soapBody = $this->buildSoapEnvelope('CancelTransaction', $soapBodyFields);

        $response = $this->soapRequest('CancelTransaction', $soapBody);
        $result = $this->parseCancelTransactionResponse($response);

        $cancelled = ($result['status'] === '0' || $result['status'] === '14');

        // Update transaction in DB
        Database::execute("
            UPDATE sepay_transactions 
            SET status = ?, sepay_status = ?, message = ?, response_data = ?, updated_at = NOW()
            WHERE transaction_ref = ?
        ", [
            $cancelled ? 'cancelled' : 'failed',
            ($result['status'] ?? '') !== '' ? (int) $result['status'] : null,
            ($result['message'] ?? '') !== '' ? $result['message'] : null,
            json_encode($result),
            $transactionRef,
        ]);

        $this->logRequest('CancelTransaction', self::WECR_URL, $soapBody, json_encode($result), $cancelled ? 200 : 400);

        return [
            'success' => $cancelled,
            'transaction_ref' => $transactionRef,
            'status' => $cancelled ? 'cancelled' : 'cancel_failed',
            'sepay_status' => (int) $result['status'],
            'message' => $result['message'] ?? $this->getStatusMessage((int) $result['status']),
        ];
    }

    // ── Transaction History ───────────────────────────────────────────

    /**
     * Get transaction history for a factuur or werkorder
     */
    public function getTransactions(?string $factuurId = null, ?int $werkorderId = null): array
    {
        $conditions = [];
        $params = [];

        if ($factuurId) {
            $conditions[] = "factuur_id = ?";
            $params[] = $factuurId;
        }
        if ($werkorderId) {
            $conditions[] = "werkorder_id = ?";
            $params[] = $werkorderId;
        }

        $where = !empty($conditions) ? 'WHERE ' . implode(' OR ', $conditions) : '';
        return Database::fetchAll("
            SELECT id, factuur_id, werkorder_id, transaction_ref, merchant_ref, amount, 
                   status, sepay_status, transaction_error, transaction_result, brand, 
                   message, transaction_time, created_at
            FROM sepay_transactions 
            {$where}
            ORDER BY created_at DESC
            LIMIT 50
        ", $params);
    }

    /**
     * Get recent transactions
     */
    public function getRecentTransactions(int $limit = 20): array
    {
        return Database::fetchAll("
            SELECT id, factuur_id, werkorder_id, transaction_ref, merchant_ref, amount,
                   status, brand, message, transaction_time, created_at
            FROM sepay_transactions
            ORDER BY created_at DESC
            LIMIT ?
        ", [$limit]);
    }

    // ── Test Connection ───────────────────────────────────────────────

    /**
     * Test WECR connection by sending a minimal SOAP request
     * We test by calling GetTransactionStatus with a dummy ref
     */
    public function testConnection(): array
    {
        $settings = $this->getFullSettings();

        if (empty($settings['login']) || empty($settings['terminal_id'])) {
            return [
                'success' => false,
                'error' => 'Vul login en terminal ID in',
            ];
        }

        if (empty($settings['private_key'])) {
            return [
                'success' => false,
                'error' => 'Genereer eerst een sleutelpaar (RSA keys)',
                'needs_keys' => true,
            ];
        }

        try {
            // Try to communicate with WECR — use GetTransactionStatus with dummy ref
            $dummyRef = 'GP-TEST-' . time();
            $result = $this->getTransactionStatus($dummyRef);

            // Status 4 = invalid parameters (expected for dummy ref) — means connection works
            // Status 2 = signature invalid — means cert not registered
            $status = $result['sepay_status'];

            if ($status === 2) {
                return [
                    'success' => false,
                    'error' => 'Signature ongeldig — certificaat nog niet geregistreerd bij SEPAY. Stuur het publiek certificaat naar it@sepay.nl',
                    'needs_registration' => true,
                    'sepay_status' => $status,
                ];
            }

            // Status 4 = invalid params (good — connection works, cert accepted)
            // Status 0 = OK
            // Status 7 = terminal not active
            return [
                'success' => in_array($status, [0, 4]),
                'message' => $this->getStatusMessage($status),
                'sepay_status' => $status,
                'connection_ok' => true,
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => 'Verbinding mislukt: ' . $e->getMessage(),
            ];
        }
    }

    // ── SOAP Communication ────────────────────────────────────────────

    private function buildSoapEnvelope(string $action, array $params): string
    {
        $xml = '<?xml version="1.0" encoding="utf-8"?>' . "\n";
        $xml .= '<soap:Envelope xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" ';
        $xml .= 'xmlns:xsd="http://www.w3.org/2001/XMLSchema" ';
        $xml .= 'xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/">' . "\n";
        $xml .= '  <soap:Body>' . "\n";
        $xml .= '    <' . $action . ' xmlns="' . self::WECR_NAMESPACE . '">' . "\n";

        foreach ($params as $key => $value) {
            $xml .= '      <' . $key . '>' . htmlspecialchars((string) $value, ENT_XML1) . '</' . $key . '>' . "\n";
        }

        $xml .= '    </' . $action . '>' . "\n";
        $xml .= '  </soap:Body>' . "\n";
        $xml .= '</soap:Envelope>';

        return $xml;
    }

    private function soapRequest(string $action, string $body): string
    {
        $ch = curl_init(self::WECR_URL);

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: text/xml; charset=utf-8',
                'SOAPAction: "' . self::WECR_NAMESPACE . '/' . $action . '"',
                'Content-Length: ' . strlen($body),
            ],
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        unset($ch);

        if ($error) {
            throw new \RuntimeException("WECR verbinding mislukt: {$error}");
        }

        if ($httpCode !== 200) {
            throw new \RuntimeException(
                "WECR fout (HTTP {$httpCode}): " . substr((string) $response, 0, 500)
            );
        }

        return (string) $response;
    }

    // ── XML Response Parsing ──────────────────────────────────────────

    private function parseStartTransactionResponse(string $xml): array
    {
        return $this->parseXmlResponse($xml, 'StartTransactionResult', [
            'key_index', 'version', 'login', 'sid', 'transactionref',
            'merchantref', 'amount', 'status', 'message', 'terminalip',
            'terminalport', 'signature',
        ]);
    }

    private function parseGetTransactionStatusResponse(string $xml): array
    {
        return $this->parseXmlResponse($xml, 'GetTransactionStatusResult', [
            'key_index', 'version', 'login', 'sid', 'transactionref',
            'merchantref', 'amount', 'transactiontime', 'transactionerror',
            'transactionresult', 'status', 'message', 'brand', 'ticket',
            'signature',
        ]);
    }

    private function parseCancelTransactionResponse(string $xml): array
    {
        return $this->parseXmlResponse($xml, 'CancelTransactionResult', [
            'key_index', 'version', 'login', 'sid', 'transactionref',
            'status', 'message', 'signature',
        ]);
    }

    private function parseXmlResponse(string $xml, string $resultElement, array $fields): array
    {
        // Remove namespace prefixes for easier parsing
        $xml = preg_replace('/(<\/?)(\w+):/', '$1$2_', $xml);
        $xml = preg_replace('/xmlns:\w+="[^"]*"/', '', $xml);

        $doc = new \DOMDocument();
        $doc->loadXML($xml, LIBXML_NONET);

        $result = [];
        foreach ($fields as $field) {
            $nodes = $doc->getElementsByTagName($field);
            if ($nodes->length > 0) {
                $result[$field] = $nodes->item(0)->textContent;
            }
        }

        return $result;
    }

    // ── Status Mapping ────────────────────────────────────────────────

    private function mapToInternalStatus(array $result): string
    {
        $status = (int) ($result['status'] ?? 99);
        $txError = (int) ($result['transactionerror'] ?? -1);

        switch ($status) {
            case 0: // OK
                return ($txError === 0) ? 'completed' : 'failed';
            case 13: // Failed
                return 'failed';
            case 14: // Cancelled
                return 'cancelled';
            case 15: // Not finished
                return 'processing';
            case 11: // Pending
                return 'pending';
            default:
                return 'failed';
        }
    }

    private function getStatusMessage(int $status): string
    {
        $messages = [
            0 => 'OK',
            1 => 'Verplichte velden ontbreken',
            2 => 'Signature ongeldig',
            4 => 'Ongeldige parameters',
            6 => 'Dubbel verzoek',
            7 => 'Terminal niet actief of niet geautoriseerd voor WECR',
            11 => 'Er staat al een transactie open voor deze terminal',
            13 => 'Transactie mislukt',
            14 => 'Transactie geannuleerd',
            15 => 'Transactie nog bezig',
            17 => 'Transactie al in verwerking, kan niet geannuleerd worden',
            99 => 'Onbekende fout',
        ];
        return $messages[$status] ?? "Onbekende status ({$status})";
    }

    private function getErrorDescription(int $errorCode): string
    {
        $errors = [
            0 => 'Transactie geslaagd',
            100 => 'Niet gehonoreerd',
            101 => 'Verlopen kaart',
            104 => 'Beperkte kaart',
            106 => 'PIN pogingen overschreden',
            107 => 'Neem contact op met kaartuitgever',
            110 => 'Ongeldig bedrag',
            111 => 'Ongeldig kaartnummer',
            116 => 'Onvoldoende saldo',
            117 => 'Foutieve PIN',
            119 => 'Transactie niet toegestaan voor klant',
            120 => 'Transactie niet toegestaan voor terminal',
            200 => 'Kaart geweigerd',
            202 => 'Verdacht van fraude',
            208 => 'Verloren kaart',
            209 => 'Gestolen kaart',
            902 => 'Ongeldige transactie',
            907 => 'Kaartuitgever niet bereikbaar',
            911 => 'Kaartuitgever timeout',
            912 => 'Kaartuitgever niet beschikbaar',
        ];
        return $errors[$errorCode] ?? "Foutcode: {$errorCode}";
    }

    /** Bedrag-binding: gerapporteerd bedrag moet exact het gestarte zijn. */
    public static function amountMatches(float $stored, mixed $reported): bool
    {
        if (!is_numeric($reported)) {
            return false;
        }
        return abs($stored - (float) $reported) < 0.005;
    }

    // ── Auto Mark Paid ────────────────────────────────────────────────

    private function autoMarkPaid(string $transactionRef): void
    {
        $tx = Database::fetchOne("
            SELECT factuur_id, werkorder_id, amount FROM sepay_transactions WHERE transaction_ref = ?
        ", [$transactionRef]);

        if (!$tx || !$tx['factuur_id']) {
            return;
        }
        $invoice = Database::fetchOne(
            'SELECT total, payment_status FROM invoices WHERE id = ? AND deleted_at IS NULL',
            [(int) $tx['factuur_id']]
        );
        if (!$invoice) {
            return;
        }
        // Alleen betaald markeren als het transactiebedrag het
        // volledige factuurbedrag dekt en de factuur nog open staat
        // (of al betaald is: dan is boeken idempotent een no-op).
        $open = in_array(
            $invoice['payment_status'] ?? '',
            ['concept', 'open', 'verstuurd', 'vervallen', 'deels_betaald', 'betaald'],
            true
        );
        if (!$open || abs((float) $invoice['total'] - (float) $tx['amount']) >= 0.01) {
            return;
        }
        // GP-040: betaald + kasboekregel atomair via de gedeelde
        // boekingsservice; eerder markeerde Sepay alleen de status.
        PaymentBookingService::bookPaidRemaining(
            (int) $tx['factuur_id'],
            'sepay',
            date('Y-m-d'),
            'Sepay betaling factuur'
        );
    }

    // ── Helpers ───────────────────────────────────────────────────────

    private function getFullSettings(): array
    {
        $settings = Database::fetchOne("SELECT * FROM sepay_settings WHERE id = 1");
        if (!$settings) {
            throw new \RuntimeException('Sepay is niet geconfigureerd');
        }
        return $settings;
    }

    private function validateSettings(array $settings): void
    {
        if (empty($settings['login'])) {
            throw new \RuntimeException('Sepay login is niet ingesteld');
        }
        if (empty($settings['terminal_id'])) {
            throw new \RuntimeException('Sepay terminal ID is niet ingesteld');
        }
        if (empty($settings['private_key'])) {
            throw new \RuntimeException('RSA sleutelpaar is niet gegenereerd. Ga naar Instellingen om keys te genereren.');
        }
    }

    private function logRequest(string $method, string $endpoint, mixed $requestData, mixed $responseData, int $httpCode): void
    {
        // __DIR__ = .../src/Services, logs = .../logs (two levels up + /logs)
        $logDir = dirname(__DIR__, 2) . '/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0755, true);
        }

        $logFile = $logDir . '/sepay.log';
        $entry = sprintf(
            "[%s] %s %s — HTTP %d\nRequest: %s\nResponse: %s\n\n",
            date('Y-m-d H:i:s'),
            $method,
            $endpoint,
            $httpCode,
            is_string($requestData) ? substr($requestData, 0, 1000) : json_encode($requestData),
            is_string($responseData) ? substr($responseData, 0, 2000) : json_encode($responseData)
        );

        @file_put_contents($logFile, $entry, FILE_APPEND | LOCK_EX);
    }
}
