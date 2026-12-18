<?php

declare(strict_types=1);

namespace GaragePro\Services;

use GaragePro\Core\Database;
use GaragePro\Core\Service;
use GaragePro\Services\Peppol\MockPeppolAccessPoint;
use GaragePro\Services\Peppol\PeppolAccessPoint;
use GaragePro\Services\Peppol\UblInvoiceBuilder;
use GaragePro\Utils\Crypto;

/**
 * PeppolService — Peppol e-Invoicing via Storecove Access Point
 *
 * Storecove REST API:
 *   - POST /document_submissions  → send UBL invoice
 *   - GET  /document_submissions/{guid} → check status
 *
 * Flow:
 * 1. Build UBL 2.1 XML from invoice data
 * 2. Submit to Storecove API
 * 3. Store document GUID + track delivery status
 *
 * @see https://www.storecove.com/docs
 */
class PeppolService extends Service
{
    private const STORECOVE_PRODUCTION = 'https://api.storecove.com/api/v2';
    private const STORECOVE_SANDBOX    = 'https://api-sandbox.storecove.com/api/v2';

    private ?array $settings = null;

    /**
     * Get Peppol settings from DB
     */
    public function getSettings(): array
    {
        if ($this->settings === null) {
            $this->settings = Database::fetchOne(
                "SELECT * FROM peppol_settings WHERE id = 1"
            ) ?: [];
            if (!empty($this->settings['api_key'])) {
                $this->settings['api_key'] = Crypto::decrypt($this->settings['api_key']);
            }
        }
        return $this->settings;
    }

    /**
     * Update Peppol settings
     */
    /** @var string[] */
    public const SETTINGS_FIELDS = [
        'api_key', 'sender_id', 'company_name', 'vat_number', 'kbo_number',
        'street', 'postal_code', 'city', 'country_code', 'iban', 'bic',
        'bank_name', 'email', 'phone', 'peppol_id', 'sandbox', 'is_active', 'access_point',
    ];

    public function updateSettings(array $data): bool
    {
        $allowed = self::SETTINGS_FIELDS;

        $sets = [];
        $params = [];
        foreach ($data as $key => $value) {
            if (in_array($key, $allowed, true)) {
                $sets[] = "{$key} = ?";
                $params[] = $key === 'api_key' ? Crypto::encrypt((string) $value) : $value;
            }
        }

        if (empty($sets)) {
            return false;
        }

        Database::execute(
            "UPDATE peppol_settings SET " . implode(', ', $sets) . " WHERE id = 1",
            $params
        );

        $this->settings = null; // Reset cache
        return true;
    }

    /**
     * Check if Peppol is properly configured and active
     */
    public function isConfigured(): bool
    {
        $s = $this->getSettings();
        if (empty($s['is_active'])) {
            return false;
        }
        if (($s['access_point'] ?? 'storecove') === 'mock') {
            return true; // Mock Access Point: geen account/credentials nodig.
        }
        return !empty($s['api_key']) && !empty($s['sender_id']);
    }

    /** Actief Access Point: mock (demo/test) of Storecove (productie). */
    public function accessPointName(): string
    {
        $name = (string) ($this->getSettings()['access_point'] ?? 'storecove');
        return $name === 'mock' ? 'mock' : 'storecove';
    }

    private function accessPoint(): PeppolAccessPoint
    {
        // Storecove verstuurt via de bestaande JSON-API (buildStorecovePayload);
        // de UBL wordt altijd gegenereerd, gevalideerd en gelogd.
        return new MockPeppolAccessPoint();
    }

    /** Normaliseer legacy statussen naar queued|sent|delivered|failed. */
    public static function normalizeStatus(?string $status): ?string
    {
        return match ($status) {
            null, '' => null,
            'pending', 'queued' => 'queued',
            'error', 'failed', 'rejected' => 'failed',
            default => $status,
        };
    }

    /**
     * Get Storecove API base URL
     */
    /** @return non-empty-string */
    private function getApiUrl(): string
    {
        $s = $this->getSettings();
        return !empty($s['sandbox']) ? self::STORECOVE_SANDBOX : self::STORECOVE_PRODUCTION;
    }

    /**
     * Send an invoice via Peppol (Storecove)
     *
     * @param int $invoiceId The invoice ID from DB
     * @return array{success: bool, document_id?: string, status?: string,
     *               access_point?: string, message?: string, error?: string,
     *               code?: string, errors?: string[]}
     */
    public function sendInvoice(int $invoiceId): array
    {
        if (!$this->isConfigured()) {
            return ['success' => false, 'error' => 'Peppol niet geconfigureerd. Ga naar Instellingen → Integraties.'];
        }

        // Load invoice + lines + customer
        $invoice = Database::fetchOne("SELECT * FROM invoices WHERE id = ?", [$invoiceId]);
        if (!$invoice) {
            return ['success' => false, 'error' => 'Factuur niet gevonden'];
        }

        if ($invoice['type'] !== 'factuur' && $invoice['type'] !== 'creditnota') {
            return ['success' => false, 'error' => 'Alleen facturen en creditnota\'s kunnen via Peppol verstuurd worden'];
        }

        if (in_array(self::normalizeStatus($invoice['peppol_status'] ?? null), ['sent', 'delivered'], true)) {
            return ['success' => false, 'error' => 'Deze factuur is al via Peppol verstuurd', 'code' => 'ALREADY_SENT'];
        }
        if (($invoice['payment_status'] ?? '') === 'concept') {
            return [
                'success' => false,
                'error' => 'Conceptfactuur kan niet via Peppol verstuurd worden; geef de factuur eerst uit',
                'code' => 'VALIDATION_ERROR',
                'errors' => ['Factuur is nog een concept'],
            ];
        }

        $lines = Database::fetchAll(
            "SELECT * FROM invoice_lines WHERE invoice_id = ? ORDER BY id",
            [$invoiceId]
        );

        $customer = null;
        if ($invoice['customer_id']) {
            $customer = Database::fetchOne(
                "SELECT * FROM customers WHERE id = ?",
                [$invoice['customer_id']]
            );
        }

        // Customer must be B2B with VAT number for Peppol
        if (!$customer || empty($customer['vat_number']) || $customer['vat_number'] === '/') {
            return ['success' => false, 'error' => 'Klant moet een geldig BTW-nummer hebben voor Peppol e-invoicing'];
        }

        // EN16931-validatie vóór verzending: duidelijke NL-fouten (422).
        $ublData = $this->ublData($invoice, $lines, $customer);
        $builder = new UblInvoiceBuilder();
        $validationErrors = $builder->validate(
            $ublData['invoice'],
            $ublData['lines'],
            $ublData['supplier'],
            $ublData['customer']
        );
        if ($validationErrors !== []) {
            Database::execute(
                "UPDATE invoices SET peppol_status = 'failed', peppol_error = ? WHERE id = ?",
                [implode('; ', $validationErrors), $invoiceId]
            );
            return [
                'success' => false,
                'error' => 'Peppol-validatie mislukt: ' . implode('; ', $validationErrors),
                'code' => 'VALIDATION_ERROR',
                'errors' => $validationErrors,
            ];
        }
        $ublXml = $builder->build(
            $ublData['invoice'],
            $ublData['lines'],
            $ublData['supplier'],
            $ublData['customer']
        );

        try {
            Database::execute(
                'UPDATE invoices SET peppol_attempts = COALESCE(peppol_attempts, 0) + 1,'
                . ' peppol_last_attempt_at = NOW() WHERE id = ?',
                [$invoiceId]
            );
            if ($this->accessPointName() === 'mock') {
                $sent = $this->accessPoint()->sendUbl($ublXml, [
                    'invoice_number' => $invoice['invoice_number'],
                    'receiver_vat' => $customer['vat_number'],
                ]);
                $documentId = (string) ($sent['document_id'] ?? '');
                Database::execute(
                    "UPDATE invoices SET peppol_status = 'sent', peppol_document_id = ?,"
                    . ' peppol_sent_at = NOW(), peppol_error = NULL WHERE id = ?',
                    [$documentId, $invoiceId]
                );
                $this->logPeppol($invoiceId, 'send_mock', $documentId, ['ubl_sha256' => hash('sha256', $ublXml)], $sent);
                return [
                    'success' => true,
                    'document_id' => $documentId,
                    'status' => 'sent',
                    'access_point' => 'mock',
                    'message' => "Factuur {$invoice['invoice_number']} verstuurd via Peppol (mock Access Point)",
                ];
            }
            // Build Storecove document submission payload
            $payload = $this->buildStorecovePayload($invoice, $lines, $customer);

            // Submit to Storecove
            $response = $this->storecoveRequest('POST', '/document_submissions', $payload);

            if (isset($response['guid'])) {
                $documentId = $response['guid'];

                // Update invoice
                Database::execute(
                    "UPDATE invoices SET peppol_status = 'sent', peppol_document_id = ?, peppol_sent_at = NOW(), peppol_error = NULL WHERE id = ?",
                    [$documentId, $invoiceId]
                );

                // Log
                $this->logPeppol($invoiceId, 'send', $documentId, $payload, $response);

                $this->logInfo("Peppol invoice {$invoice['invoice_number']} sent, doc ID: {$documentId}");

                return [
                    'success' => true,
                    'document_id' => $documentId,
                    'status' => 'sent',
                    'access_point' => 'storecove',
                    'message' => "Factuur {$invoice['invoice_number']} verstuurd via Peppol",
                ];
            }

            $error = $response['error'] ?? $response['message'] ?? 'Onbekende fout bij Storecove';
            Database::execute(
                "UPDATE invoices SET peppol_status = 'failed', peppol_error = ? WHERE id = ?",
                [$error, $invoiceId]
            );
            $this->logPeppol($invoiceId, 'error', null, $payload, $response, $error);

            return ['success' => false, 'error' => $error];
        } catch (\Exception $e) {
            $errorMsg = $e->getMessage();
            Database::execute(
                "UPDATE invoices SET peppol_status = 'failed', peppol_error = ? WHERE id = ?",
                [$errorMsg, $invoiceId]
            );
            $this->logPeppol($invoiceId, 'error', null, null, null, $errorMsg);
            $this->logError("Peppol send failed for invoice {$invoiceId}: {$errorMsg}");

            return ['success' => false, 'error' => "Verzending mislukt: {$errorMsg}"];
        }
    }

    /**
     * Check delivery status of a Peppol invoice
     */
    public function checkStatus(int $invoiceId): array
    {
        $invoice = Database::fetchOne("SELECT * FROM invoices WHERE id = ?", [$invoiceId]);
        if (!$invoice) {
            return ['success' => false, 'error' => 'Factuur niet gevonden', 'code' => 'NOT_FOUND'];
        }
        if (empty($invoice['peppol_document_id'])) {
            return [
                'success' => true,
                'status' => self::normalizeStatus($invoice['peppol_status'] ?? null),
                'document_id' => null,
                'attempts' => (int) ($invoice['peppol_attempts'] ?? 0),
                'error' => $invoice['peppol_error'] ?? null,
                'queued_at' => $invoice['peppol_queued_at'] ?? null,
                'sent_at' => $invoice['peppol_sent_at'] ?? null,
                'delivered_at' => $invoice['peppol_delivered_at'] ?? null,
            ];
        }
        if ($this->accessPointName() === 'mock') {
            $mock = $this->accessPoint()->status((string) $invoice['peppol_document_id']);
            $status = (string) ($mock['status'] ?? 'sent');
            if ($status !== self::normalizeStatus($invoice['peppol_status'] ?? null)) {
                Database::execute(
                    'UPDATE invoices SET peppol_status = ?,'
                    . ' peppol_delivered_at = CASE WHEN ? = \'delivered\' THEN NOW() ELSE peppol_delivered_at END'
                    . ' WHERE id = ?',
                    [$status, $status, $invoiceId]
                );
                $this->logPeppol($invoiceId, 'status_check', $invoice['peppol_document_id'], null, $mock);
            }
            return [
                'success' => true,
                'status' => $status,
                'document_id' => $invoice['peppol_document_id'],
                'attempts' => (int) ($invoice['peppol_attempts'] ?? 0),
                'error' => null,
                'sent_at' => $invoice['peppol_sent_at'] ?? null,
                'delivered_at' => $status === 'delivered'
                    ? ($invoice['peppol_delivered_at'] ?? date('Y-m-d H:i:s')) : null,
            ];
        }

        try {
            $response = $this->storecoveRequest(
                'GET',
                '/document_submissions/' . $invoice['peppol_document_id']
            );

            $status = $response['status'] ?? 'unknown';
            $peppolStatus = $this->mapStorecoveStatus($status);

            // Update if status changed
            if ($peppolStatus !== $invoice['peppol_status']) {
                $updates = ['peppol_status' => $peppolStatus];
                $sql = "UPDATE invoices SET peppol_status = ?";
                $params = [$peppolStatus];

                if ($peppolStatus === 'delivered') {
                    $sql .= ", peppol_delivered_at = NOW()";
                }
                if ($peppolStatus === 'failed') {
                    $error = $response['error_message'] ?? 'Aflevering mislukt';
                    $sql .= ", peppol_error = ?";
                    $params[] = $error;
                }

                $sql .= " WHERE id = ?";
                $params[] = $invoiceId;
                Database::execute($sql, $params);

                $this->logPeppol($invoiceId, 'status_check', $invoice['peppol_document_id'], null, $response);
            }

            return [
                'success' => true,
                'status' => $peppolStatus,
                'storecove_status' => $status,
                'document_id' => $invoice['peppol_document_id'],
                'sent_at' => $invoice['peppol_sent_at'],
                'delivered_at' => $invoice['peppol_delivered_at'] ?? null,
            ];
        } catch (\Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Get Peppol log for an invoice
     */
    public function getLog(int $invoiceId): array
    {
        return Database::fetchAll(
            "SELECT id, action, storecove_id, error_message, created_at
             FROM peppol_log WHERE invoice_id = ? ORDER BY created_at DESC LIMIT 50",
            [$invoiceId]
        );
    }

    /**
     * Build Storecove document submission payload
     *
     * Storecove accepts JSON with embedded invoice data.
     * They convert to UBL and send via Peppol network.
     *
     * @see https://www.storecove.com/docs/#_document_submissions
     */
    private function buildStorecovePayload(array $invoice, array $lines, array $customer): array
    {
        $settings = $this->getSettings();

        // Normalize VAT numbers (strip spaces, dots)
        $senderVat = $this->normalizeVat($settings['vat_number']);
        $receiverVat = $this->normalizeVat($customer['vat_number'] ?? '');

        // Determine receiver country from VAT prefix or customer data
        $receiverCountry = $this->getCountryFromVat($receiverVat) ?: ($customer['country'] ?? 'BE');
        if (strlen($receiverCountry) > 2) {
            // Map full name to code
            $countryMap = ['België' => 'BE', 'Nederland' => 'NL', 'Duitsland' => 'DE', 'Frankrijk' => 'FR', 'Luxemburg' => 'LU'];
            $receiverCountry = $countryMap[$receiverCountry] ?? 'BE';
        }

        // Build invoice lines
        $invoiceLines = [];
        foreach ($lines as $i => $line) {
            $lineNet = round((float)$line['quantity'] * (float)$line['unit_price'], 2);
            $vatRate = (float)$line['vat_percentage'];

            $invoiceLines[] = [
                'lineId' => (string)($i + 1),
                'description' => $line['description'],
                'quantity' => (float)$line['quantity'],
                'quantityUnitCode' => 'C62', // Unit (stuks)
                'amountExcludingVat' => $lineNet,
                'itemPrice' => (float)$line['unit_price'],
                'tax' => [
                    'percentage' => $vatRate,
                    'country' => $settings['country_code'] ?? 'BE',
                ],
            ];
        }

        // Build payment info
        $paymentMeans = [
            'code' => '30', // Credit transfer
            'iban' => preg_replace('/\s+/', '', $settings['iban'] ?? ''),
            'holder' => $settings['company_name'],
        ];

        // Payment reference (gestructureerde mededeling)
        $paymentId = $this->generateOGM($invoice['id']);

        // Document type
        $documentType = $invoice['type'] === 'creditnota' ? 'creditnote' : 'invoice';

        // Bepaal tax subtotals per percentage
        $taxSubtotals = [];
        foreach ($lines as $line) {
            $rate = (float)$line['vat_percentage'];
            $lineNet = round((float)$line['quantity'] * (float)$line['unit_price'], 2);
            $lineVat = round($lineNet * $rate / 100, 2);
            $key = (string)$rate;
            if (!isset($taxSubtotals[$key])) {
                $taxSubtotals[$key] = ['percentage' => $rate, 'taxableAmount' => 0, 'taxAmount' => 0];
            }
            $taxSubtotals[$key]['taxableAmount'] += $lineNet;
            $taxSubtotals[$key]['taxAmount'] += $lineVat;
        }

        $payload = [
            'legalEntityId' => (int)$settings['sender_id'],
            'idempotencyGuid' => $this->generateIdempotencyKey($invoice),
            'routing' => [
                'eIdentifiers' => [],
                'emails' => [$customer['email'] ?? ''],
            ],
            'document' => [
                'documentType' => $documentType,
                'invoice' => [
                    'invoiceNumber' => $invoice['invoice_number'],
                    'issueDate' => $invoice['issue_date'],
                    'dueDate' => $invoice['due_date'],
                    'invoiceCurrencyCode' => 'EUR',
                    'accountingSupplierParty' => [
                        'party' => [
                            'companyName' => $settings['company_name'],
                            'address' => [
                                'street1' => $settings['street'],
                                'zip' => $settings['postal_code'],
                                'city' => $settings['city'],
                                'country' => $settings['country_code'],
                            ],
                        ],
                    ],
                    'accountingCustomerParty' => [
                        'party' => [
                            'companyName' => $customer['company_name'] ?: trim(($customer['first_name'] ?? '') . ' ' . ($customer['name'] ?? '')),
                            'address' => [
                                'street1' => $customer['address'] ?? '',
                                'zip' => $customer['postal_code'] ?? '',
                                'city' => $customer['city'] ?? '',
                                'country' => $receiverCountry,
                            ],
                        ],
                    ],
                    'invoiceLines' => $invoiceLines,
                    'paymentMeansArray' => [$paymentMeans],
                    'paymentTerms' => [
                        'note' => "Betaling binnen " . $this->daysBetween($invoice['issue_date'], $invoice['due_date']) . " dagen",
                    ],
                    'amountIncludingVat' => (float)($invoice['total'] ?? 0),
                    'taxSubtotals' => array_values(array_map(function ($t) use ($settings) {
                        return [
                            'taxableAmount' => round($t['taxableAmount'], 2),
                            'taxAmount' => round($t['taxAmount'], 2),
                            'percentage' => $t['percentage'],
                            'country' => $settings['country_code'] ?? 'BE',
                        ];
                    }, $taxSubtotals)),
                ],
            ],
        ];

        // Add receiver Peppol eIdentifier if available
        if (!empty($customer['peppol_id'])) {
            $payload['routing']['eIdentifiers'][] = [
                'scheme' => 'BE:EN',
                'id' => $customer['peppol_id'],
            ];
        } elseif (!empty($receiverVat)) {
            // Use VAT number as identifier
            $scheme = $this->getPeppolScheme($receiverCountry);
            $payload['routing']['eIdentifiers'][] = [
                'scheme' => $scheme,
                'id' => $receiverVat,
            ];
        }

        // Add payment reference
        if ($paymentId) {
            $payload['document']['invoice']['paymentMeansArray'][0]['paymentId'] = $paymentId;
        }

        // For creditnota: add reference to original invoice
        if ($invoice['type'] === 'creditnota') {
            $payload['document']['invoice']['documentType'] = 'creditnote';
        }

        return $payload;
    }

    /**
     * Make HTTP request to Storecove API
     */
    private function storecoveRequest(string $method, string $endpoint, ?array $body = null): array
    {
        $settings = $this->getSettings();
        $url = $this->getApiUrl() . $endpoint;

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . ($settings['api_key'] ?? ''),
                'Content-Type: application/json',
                'Accept: application/json',
            ],
        ]);

        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            if ($body) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, (string) json_encode($body));
            }
        }

        $responseBody = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        unset($ch);

        if ($curlError) {
            throw new \RuntimeException("Storecove API fout: {$curlError}");
        }

        $response = json_decode(is_string($responseBody) && $responseBody !== '' ? $responseBody : '{}', true) ?: [];

        if ($httpCode >= 400) {
            $errorMsg = $response['errors'][0] ?? $response['error'] ?? $response['message'] ?? "HTTP {$httpCode}";
            if (is_array($errorMsg)) {
                $errorMsg = json_encode($errorMsg);
            }
            throw new \RuntimeException("Storecove API fout ({$httpCode}): {$errorMsg}");
        }

        return $response;
    }

    /**
     * Map Storecove delivery status to our peppol_status enum
     */
    private function mapStorecoveStatus(string $status): string
    {
        return match (strtolower($status)) {
            'sent', 'sending'     => 'sent',
            'delivered', 'received' => 'delivered',
            'error', 'failed', 'rejected' => 'failed',
            default => 'pending',
        };
    }

    /**
     * Log Peppol action to audit trail
     */
    private function logPeppol(
        int $invoiceId,
        string $action,
        ?string $storecoveId = null,
        ?array $requestData = null,
        ?array $responseData = null,
        ?string $errorMessage = null
    ): void {
        Database::execute(
            "INSERT INTO peppol_log (invoice_id, action, storecove_id, request_data, response_data, error_message)
             VALUES (?, ?, ?, ?, ?, ?)",
            [
                $invoiceId,
                $action,
                $storecoveId,
                $requestData ? json_encode($requestData) : null,
                $responseData ? json_encode($responseData) : null,
                $errorMessage,
            ]
        );
    }

    /**
     * Normalize VAT number — remove spaces, dots, dashes
     */
    private function normalizeVat(string $vat): string
    {
        return preg_replace('/[\s.\-\/]/', '', trim($vat));
    }

    /**
     * Extract country code from VAT number
     */
    private function getCountryFromVat(string $vat): string
    {
        if (preg_match('/^(BE|NL|DE|FR|LU|AT|IT|ES|PT|RO|PL|CZ|DK|SE|FI|IE|EL|HR|BG|SI|SK|HU|LT|LV|EE|CY|MT)\d/i', $vat, $m)) {
            return strtoupper($m[1]);
        }
        return '';
    }

    /**
     * Get Peppol scheme for a country
     */
    private function getPeppolScheme(string $countryCode): string
    {
        return match (strtoupper($countryCode)) {
            'BE' => 'BE:EN',    // Belgian Enterprise Number
            'NL' => 'NL:KVK',   // Dutch KVK
            'DE' => 'DE:LWID',
            'FR' => 'FR:SIRENE',
            'IT' => 'IT:IVA',
            'ES' => 'ES:VAT',
            default => 'EU:VAT',
        };
    }

    /**
     * Generate OGM/gestructureerde mededeling (Belgian structured payment reference)
     * Format: +++XXX/XXXX/XXXXX+++
     */
    private function generateOGM(int $invoiceId): string
    {
        return BelgianInvoice::structuredReference($invoiceId);
    }

    /**
     * Generate idempotency key to prevent duplicate submissions
     */
    private function generateIdempotencyKey(array $invoice): string
    {
        return md5('garagepro_' . $invoice['id'] . '_' . $invoice['invoice_number'] . '_' . ($invoice['updated_at'] ?? ''));
    }

    /**
     * Calculate days between two dates
     */
    private function daysBetween(string $from, string $to): int
    {
        $d1 = new \DateTime($from);
        $d2 = new \DateTime($to);
        return max(0, (int)$d1->diff($d2)->days);
    }


    // ── UBL / validatie / queue / lookup / inkomend (v39) ─────────────

    /**
     * Genormaliseerde UBL-input uit DB-rijen. Leverancier: company_settings
     * met peppol_settings als fallback/aanvulling.
     *
     * @param array<string, mixed> $invoice
     * @param array<int, array<string, mixed>> $lines
     * @param array<string, mixed> $customer
     * @return array{invoice: array<string, mixed>, lines: array<int, array<string, mixed>>,
     *               supplier: array<string, mixed>, customer: array<string, mixed>}
     */
    public function ublData(array $invoice, array $lines, array $customer): array
    {
        $settings = $this->getSettings();
        $company = [];
        try {
            $company = Database::fetchOne('SELECT * FROM company_settings WHERE id = 1') ?: [];
        } catch (\Throwable) {
            $company = [];
        }
        $pick = static fn(array $a, array $b, string $ka, string $kb): string =>
            trim((string) ($a[$ka] ?? '')) !== '' ? (string) $a[$ka] : (string) ($b[$kb] ?? '');
        $originalNumber = '';
        if (!empty($invoice['original_invoice_id'])) {
            $original = Database::fetchOne(
                'SELECT invoice_number FROM invoices WHERE id = ?',
                [(int) $invoice['original_invoice_id']]
            );
            $originalNumber = (string) ($original['invoice_number'] ?? '');
        }
        $customerCountry = $this->getCountryFromVat($this->normalizeVat((string) ($customer['vat_number'] ?? '')));
        if ($customerCountry === '') {
            $raw = (string) ($customer['country'] ?? 'BE');
            $map = ['België' => 'BE', 'Belgie' => 'BE', 'Nederland' => 'NL', 'Duitsland' => 'DE',
                'Frankrijk' => 'FR', 'Luxemburg' => 'LU'];
            $customerCountry = strlen($raw) === 2 ? strtoupper($raw) : ($map[$raw] ?? 'BE');
        }
        return [
            'invoice' => [
                'invoice_number' => $invoice['invoice_number'] ?? '',
                'type' => $invoice['type'] ?? 'factuur',
                'issue_date' => $invoice['issue_date'] ?? '',
                'due_date' => $invoice['due_date'] ?? '',
                'service_date' => $invoice['service_date'] ?? null,
                'structured_reference' => $invoice['structured_reference']
                    ?? BelgianInvoice::structuredReference((int) ($invoice['id'] ?? 0)),
                'vat_regime' => $invoice['vat_regime'] ?? 'standaard',
                'original_invoice_number' => $originalNumber,
                'notes' => $invoice['notes'] ?? null,
            ],
            'lines' => $lines,
            'supplier' => [
                'name' => $pick($company, $settings, 'company_name', 'company_name'),
                'street' => $pick($company, $settings, 'address', 'street'),
                'postal_code' => $pick($company, $settings, 'postal_code', 'postal_code'),
                'city' => $pick($company, $settings, 'city', 'city'),
                'country_code' => (string) ($settings['country_code'] ?? 'BE'),
                'vat_number' => $pick($company, $settings, 'vat_number', 'vat_number'),
                'enterprise_number' => $pick($company, $settings, 'kbo_number', 'kbo_number'),
                'iban' => $pick($company, $settings, 'iban', 'iban'),
                'bic' => $pick($company, $settings, 'bic', 'bic'),
                'email' => $pick($company, $settings, 'email', 'email'),
            ],
            'customer' => [
                'name' => ($customer['company_name'] ?? '')
                    ?: trim(($customer['first_name'] ?? '') . ' ' . ($customer['name'] ?? '')),
                'street' => $customer['address'] ?? '',
                'postal_code' => $customer['postal_code'] ?? '',
                'city' => $customer['city'] ?? '',
                'country_code' => $customerCountry,
                'vat_number' => $customer['vat_number'] ?? '',
                'enterprise_number' => $customer['peppol_id'] ?? '',
                'email' => $customer['email'] ?? '',
            ],
        ];
    }

    /** @return array{invoice: array<string, mixed>, lines: array<int, array<string, mixed>>, customer: array<string, mixed>}|null */
    private function loadInvoiceParts(int $invoiceId): ?array
    {
        $invoice = Database::fetchOne('SELECT * FROM invoices WHERE id = ?', [$invoiceId]);
        if (!$invoice) {
            return null;
        }
        $lines = Database::fetchAll(
            'SELECT * FROM invoice_lines WHERE invoice_id = ? ORDER BY id',
            [$invoiceId]
        );
        $customer = !empty($invoice['customer_id'])
            ? (Database::fetchOne('SELECT * FROM customers WHERE id = ?', [$invoice['customer_id']]) ?: [])
            : [];
        return ['invoice' => $invoice, 'lines' => $lines, 'customer' => $customer];
    }

    /**
     * Valideer een factuur voor Peppol zonder te versturen.
     *
     * @return array{success: bool, valid: bool, errors: string[], status: ?string}
     */
    public function validateInvoice(int $invoiceId): array
    {
        $parts = $this->loadInvoiceParts($invoiceId);
        if ($parts === null) {
            return ['success' => false, 'valid' => false, 'errors' => ['Factuur niet gevonden'], 'status' => null];
        }
        $data = $this->ublData($parts['invoice'], $parts['lines'], $parts['customer']);
        $errors = (new UblInvoiceBuilder())->validate(
            $data['invoice'],
            $data['lines'],
            $data['supplier'],
            $data['customer']
        );
        if (($parts['invoice']['payment_status'] ?? '') === 'concept') {
            $errors[] = 'Factuur is nog een concept; geef ze eerst uit';
        }
        return [
            'success' => true,
            'valid' => $errors === [],
            'errors' => $errors,
            'status' => self::normalizeStatus($parts['invoice']['peppol_status'] ?? null),
        ];
    }

    /**
     * Genereer de UBL-XML (preview/download) zonder te versturen.
     *
     * @return array{success: bool, xml?: string, errors?: string[], filename?: string}
     */
    public function generateUbl(int $invoiceId): array
    {
        $parts = $this->loadInvoiceParts($invoiceId);
        if ($parts === null) {
            return ['success' => false, 'errors' => ['Factuur niet gevonden']];
        }
        $data = $this->ublData($parts['invoice'], $parts['lines'], $parts['customer']);
        $builder = new UblInvoiceBuilder();
        $errors = $builder->validate($data['invoice'], $data['lines'], $data['supplier'], $data['customer']);
        if ($errors !== []) {
            return ['success' => false, 'errors' => $errors];
        }
        return [
            'success' => true,
            'xml' => $builder->build($data['invoice'], $data['lines'], $data['supplier'], $data['customer']),
            'filename' => 'peppol-' . ($parts['invoice']['invoice_number'] ?? $invoiceId) . '.xml',
        ];
    }

    /**
     * Zet verzending klaar (status queued + job). De worker voert
     * sendInvoice() uit; bij falen blijft status failed + retry mogelijk.
     *
     * @return array{success: bool, status?: string, job_id?: int, error?: string, code?: string, errors?: string[]}
     */
    public function queueInvoice(int $invoiceId, bool $isRetry = false): array
    {
        $invoice = Database::fetchOne('SELECT * FROM invoices WHERE id = ?', [$invoiceId]);
        if (!$invoice) {
            return ['success' => false, 'error' => 'Factuur niet gevonden', 'code' => 'NOT_FOUND'];
        }
        $status = self::normalizeStatus($invoice['peppol_status'] ?? null);
        if (in_array($status, ['sent', 'delivered'], true)) {
            return ['success' => false, 'error' => 'Deze factuur is al via Peppol verstuurd', 'code' => 'ALREADY_SENT'];
        }
        if ($isRetry && $status !== 'failed') {
            return [
                'success' => false,
                'error' => 'Alleen een mislukte Peppol-verzending kan opnieuw geprobeerd worden',
                'code' => 'VALIDATION_ERROR',
            ];
        }
        $validation = $this->validateInvoice($invoiceId);
        if (!$validation['valid']) {
            return [
                'success' => false,
                'error' => 'Peppol-validatie mislukt: ' . implode('; ', $validation['errors']),
                'code' => 'VALIDATION_ERROR',
                'errors' => $validation['errors'],
            ];
        }
        Database::execute(
            "UPDATE invoices SET peppol_status = 'queued', peppol_queued_at = NOW(), peppol_error = NULL WHERE id = ?",
            [$invoiceId]
        );
        $jobId = JobQueue::dispatch(new \GaragePro\Jobs\SendPeppolJob($invoiceId));
        $this->logPeppol($invoiceId, $isRetry ? 'retry_queued' : 'queued', null, ['job_id' => $jobId], null);
        return ['success' => true, 'status' => 'queued', 'job_id' => $jobId];
    }

    /** Peppol-first check op btw-nummer (formaat + adapter-lookup). */
    public function lookupParticipant(string $vatNumber): array
    {
        if ($this->accessPointName() === 'mock' || !$this->isConfigured()) {
            $result = (new MockPeppolAccessPoint())->lookupParticipant($vatNumber);
            $result['access_point'] = $this->accessPointName();
            return $result;
        }
        // Storecove heeft geen gratis SMP-lookup in deze integratie;
        // formaat/checksum blijft de Peppol-first check, registered=null.
        $result = (new MockPeppolAccessPoint())->lookupParticipant($vatNumber);
        $result['source'] = 'format_check';
        $result['access_point'] = 'storecove';
        return $result;
    }

    /**
     * Importeer een inkomende leveranciers-UBL. Idempotent op
     * leverancier + factuurnummer.
     *
     * @return array{success: bool, duplicate?: bool, incoming?: array<string, mixed>,
     *               errors?: string[], error?: string, code?: string}
     */
    public function importIncomingUbl(string $xml): array
    {
        $parsed = (new UblInvoiceBuilder())->parse($xml);
        if (!$parsed['ok']) {
            return [
                'success' => false,
                'error' => 'Inkomende UBL ongeldig: ' . implode('; ', $parsed['errors']),
                'code' => 'VALIDATION_ERROR',
                'errors' => $parsed['errors'],
            ];
        }
        $d = $parsed['data'];
        $existing = Database::fetchOne(
            'SELECT * FROM incoming_invoices WHERE supplier_key = ? AND invoice_number = ?',
            [$d['supplier_key'], $d['invoice_number']]
        );
        if ($existing) {
            return ['success' => true, 'duplicate' => true, 'incoming' => $this->presentIncoming($existing)];
        }
        Database::execute(
            'INSERT INTO incoming_invoices
                (supplier_key, supplier_name, supplier_vat, invoice_number, type,
                 issue_date, due_date, currency, payment_reference, iban,
                 subtotal, vat_amount, total, lines_json, ubl_xml, ubl_hash, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $d['supplier_key'],
                $d['supplier_name'],
                $d['supplier_vat'] !== '' ? $d['supplier_vat'] : null,
                $d['invoice_number'],
                $d['type'],
                $d['issue_date'] !== '' ? $d['issue_date'] : null,
                $d['due_date'] !== '' ? $d['due_date'] : null,
                $d['currency'],
                $d['payment_reference'] !== '' ? $d['payment_reference'] : null,
                $d['iban'] !== '' ? $d['iban'] : null,
                $d['tax_exclusive'],
                $d['tax_amount'],
                $d['payable'],
                json_encode($d['lines']),
                $xml,
                hash('sha256', $xml),
                'ontvangen',
            ]
        );
        $row = Database::fetchOne(
            'SELECT * FROM incoming_invoices WHERE supplier_key = ? AND invoice_number = ?',
            [$d['supplier_key'], $d['invoice_number']]
        ) ?: [];
        return ['success' => true, 'duplicate' => false, 'incoming' => $this->presentIncoming($row)];
    }

    /** @return array<int, array<string, mixed>> */
    public function listIncoming(int $limit = 100): array
    {
        $limit = max(1, min($limit, 500));
        $rows = Database::fetchAll(
            "SELECT * FROM incoming_invoices ORDER BY id DESC LIMIT {$limit}"
        );
        return array_map(fn(array $row): array => $this->presentIncoming($row), $rows);
    }

    /** @return array<string, mixed>|null */
    public function getIncoming(int $id): ?array
    {
        $row = Database::fetchOne('SELECT * FROM incoming_invoices WHERE id = ?', [$id]);
        return $row ? $this->presentIncoming($row, true) : null;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function presentIncoming(array $row, bool $withXml = false): array
    {
        $lines = json_decode((string) ($row['lines_json'] ?? '[]'), true);
        $out = [
            'id' => (int) $row['id'],
            'supplier_name' => $row['supplier_name'],
            'supplier_vat' => $row['supplier_vat'],
            'invoice_number' => $row['invoice_number'],
            'type' => $row['type'],
            'issue_date' => $row['issue_date'],
            'due_date' => $row['due_date'],
            'currency' => $row['currency'],
            'payment_reference' => $row['payment_reference'],
            'iban' => $row['iban'],
            'subtotal' => (float) $row['subtotal'],
            'vat_amount' => (float) $row['vat_amount'],
            'total' => (float) $row['total'],
            'status' => $row['status'],
            'lines' => is_array($lines) ? $lines : [],
            'created_at' => $row['created_at'] ?? null,
        ];
        if ($withXml) {
            $out['ubl_xml'] = $row['ubl_xml'] ?? null;
        }
        return $out;
    }

    /**
     * Test connection to Storecove API
     */
    public function testConnection(): array
    {
        if ($this->accessPointName() === 'mock') {
            return [
                'success' => true,
                'message' => 'Mock Access Point actief (demo/test, geen echt Peppol-verkeer)',
                'access_point' => 'mock',
            ];
        }
        if (empty($this->getSettings()['api_key'])) {
            return ['success' => false, 'error' => 'Geen API key ingesteld'];
        }

        try {
            $response = $this->storecoveRequest('GET', '/legal_entities');

            return [
                'success' => true,
                'message' => 'Verbinding met Storecove OK',
                'entities' => $response,
            ];
        } catch (\Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
}
