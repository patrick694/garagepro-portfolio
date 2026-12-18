<?php

declare(strict_types=1);

namespace GaragePro\Services;

use GaragePro\Core\Database;
use GaragePro\Core\Service;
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
        'bank_name', 'email', 'phone', 'peppol_id', 'sandbox', 'is_active',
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
        return !empty($s['api_key'])
            && !empty($s['sender_id'])
            && !empty($s['is_active']);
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
     * @return array{success: bool, document_id?: string, error?: string}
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

        if ($invoice['peppol_status'] === 'sent' || $invoice['peppol_status'] === 'delivered') {
            return ['success' => false, 'error' => 'Deze factuur is al via Peppol verstuurd'];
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

        try {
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
                    'message' => "Factuur {$invoice['invoice_number']} verstuurd via Peppol",
                ];
            }

            $error = $response['error'] ?? $response['message'] ?? 'Onbekende fout bij Storecove';
            Database::execute(
                "UPDATE invoices SET peppol_status = 'error', peppol_error = ? WHERE id = ?",
                [$error, $invoiceId]
            );
            $this->logPeppol($invoiceId, 'error', null, $payload, $response, $error);

            return ['success' => false, 'error' => $error];
        } catch (\Exception $e) {
            $errorMsg = $e->getMessage();
            Database::execute(
                "UPDATE invoices SET peppol_status = 'error', peppol_error = ? WHERE id = ?",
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
        if (!$invoice || empty($invoice['peppol_document_id'])) {
            return ['success' => false, 'error' => 'Geen Peppol document ID gevonden'];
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
                if ($peppolStatus === 'error') {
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
            'error', 'failed', 'rejected' => 'error',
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
        $base = str_pad((string)$invoiceId, 10, '0', STR_PAD_LEFT);
        $mod = (int)$base % 97;
        if ($mod === 0) {
            $mod = 97;
        }
        $full = $base . str_pad((string)$mod, 2, '0', STR_PAD_LEFT);
        return '+++' . substr($full, 0, 3) . '/' . substr($full, 3, 4) . '/' . substr($full, 7, 5) . '+++';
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

    /**
     * Test connection to Storecove API
     */
    public function testConnection(): array
    {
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
