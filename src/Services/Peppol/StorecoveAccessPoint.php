<?php

declare(strict_types=1);

namespace GaragePro\Services\Peppol;

/**
 * StorecoveAccessPoint — stuurt de ruwe UBL BIS 3.0 XML naar
 * Storecove in plaats van een JSON-factuur die Storecove opnieuw
 * moet opbouwen. Zo is exact de gevalideerde UBL (zoals getoond
 * via GET /peppol/ubl/{id}) wat over Peppol vertrekt.
 *
 * Payload (POST {api}/document_submissions, Bearer api_key):
 * {
 *   "legalEntityId": 123,
 *   "idempotencyGuid": "<uuid-achtige sleutel per factuurversie>",
 *   "routing": {"eIdentifiers": [{"scheme": "BE:EN", "id": "0123456749"}]},
 *   "document": {
 *     "documentType": "invoice" | "creditnote",
 *     "rawDocumentData": {"document": "<base64 van de UBL XML>"}
 *   }
 * }
 * Response: {"guid": "..."} → document_id voor status-opvolging
 * (GET /document_submissions/{guid}).
 *
 * De HTTP-transport is injecteerbaar zodat tests zonder echte
 * credentials/netwerk de exacte payload kunnen verifiëren.
 */
class StorecoveAccessPoint implements PeppolAccessPoint
{
    public const PRODUCTION_URL = 'https://api.storecove.com/api/v2';
    public const SANDBOX_URL = 'https://api-sandbox.storecove.com/api/v2';

    /** @var callable(string, string, ?array): array{status: int, body: array<string, mixed>} */
    private $transport;

    /**
     * @param array<string, mixed> $settings peppol_settings (api_key al gedecodeerd)
     * @param callable(string, string, ?array): array{status: int, body: array<string, mixed>}|null $transport
     *        (method, url, jsonBody) → status + gedecodeerde JSON-body.
     */
    public function __construct(private array $settings, ?callable $transport = null)
    {
        $this->transport = $transport ?? fn(string $method, string $url, ?array $body): array =>
            $this->curlRequest($method, $url, $body);
    }

    public function baseUrl(): string
    {
        return !empty($this->settings['sandbox']) ? self::SANDBOX_URL : self::PRODUCTION_URL;
    }

    /**
     * Bouw de raw-UBL submission-payload (puur, testbaar).
     *
     * @param array<string, mixed> $context invoice_number, document_type
     *        (invoice|creditnote), receiver_enterprise_number,
     *        receiver_scheme (default BE:EN), idempotency_guid
     * @return array<string, mixed>
     */
    public function buildPayload(string $ublXml, array $context): array
    {
        $enterprise = preg_replace('/\D/', '', (string) ($context['receiver_enterprise_number'] ?? '')) ?? '';
        $scheme = (string) ($context['receiver_scheme'] ?? 'BE:EN');
        $documentType = ($context['document_type'] ?? 'invoice') === 'creditnote'
            ? 'creditnote' : 'invoice';
        $idempotency = (string) ($context['idempotency_guid'] ?? '');
        if ($idempotency === '') {
            // Deterministisch per UBL-inhoud: retry van dezelfde
            // factuurversie geeft dezelfde guid (geen dubbele zending).
            $idempotency = self::uuidFromHash(hash('sha256', $ublXml));
        }
        return [
            'legalEntityId' => (int) ($this->settings['sender_id'] ?? 0),
            'idempotencyGuid' => $idempotency,
            'routing' => [
                'eIdentifiers' => $enterprise !== ''
                    ? [['scheme' => $scheme, 'id' => $enterprise]]
                    : [],
            ],
            'document' => [
                'documentType' => $documentType,
                'rawDocumentData' => [
                    'document' => base64_encode($ublXml),
                ],
            ],
        ];
    }

    /**
     * Payload zonder de XML zelf, voor logging/audit (geen factuur-
     * inhoud in peppol_log).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public static function payloadForLog(array $payload, string $ublXml): array
    {
        $copy = $payload;
        $copy['document']['rawDocumentData'] = [
            'document' => '[base64 UBL, ' . strlen($ublXml) . ' bytes]',
            'ubl_sha256' => hash('sha256', $ublXml),
        ];
        return $copy;
    }

    public function sendUbl(string $ublXml, array $context): array
    {
        if (empty($this->settings['api_key']) || empty($this->settings['sender_id'])) {
            return ['success' => false, 'error' => 'Storecove niet geconfigureerd (API key of sender ontbreekt)'];
        }
        $payload = $this->buildPayload($ublXml, $context);
        if (($payload['routing']['eIdentifiers'] ?? []) === []) {
            return ['success' => false, 'error' => 'Ontvanger heeft geen Peppol-identifier (ondernemingsnummer ontbreekt)'];
        }
        try {
            $response = ($this->transport)('POST', $this->baseUrl() . '/document_submissions', $payload);
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => 'Storecove API fout: ' . $e->getMessage(), 'payload' => self::payloadForLog($payload, $ublXml)];
        }
        $status = (int) $response['status'];
        $body = $response['body'];
        if ($status >= 200 && $status < 300 && !empty($body['guid'])) {
            return [
                'success' => true,
                'document_id' => (string) $body['guid'],
                'status' => 'sent',
                'payload' => self::payloadForLog($payload, $ublXml),
                'response' => $body,
            ];
        }
        $error = $body['errors'][0] ?? $body['error'] ?? $body['message'] ?? "HTTP {$status}";
        if (is_array($error)) {
            $error = (string) json_encode($error);
        }
        return [
            'success' => false,
            'error' => "Storecove API fout ({$status}): {$error}",
            'payload' => self::payloadForLog($payload, $ublXml),
            'response' => $body,
        ];
    }

    public function status(string $documentId): array
    {
        try {
            $response = ($this->transport)(
                'GET',
                $this->baseUrl() . '/document_submissions/' . rawurlencode($documentId),
                null
            );
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => 'Storecove API fout: ' . $e->getMessage()];
        }
        $status = (int) $response['status'];
        $body = $response['body'];
        if ($status < 200 || $status >= 300) {
            return ['success' => false, 'error' => "Storecove API fout ({$status})"];
        }
        return [
            'success' => true,
            'status' => self::mapStatus((string) ($body['status'] ?? 'unknown')),
            'storecove_status' => (string) ($body['status'] ?? 'unknown'),
            'response' => $body,
        ];
    }

    /** Registratiecheck loopt via SML/SMP, niet via Storecove. */
    public function lookupParticipant(string $vatNumber): array
    {
        return (new SmpLookupService())->lookup($vatNumber);
    }

    public static function mapStatus(string $status): string
    {
        return match (strtolower($status)) {
            'sent', 'sending' => 'sent',
            'delivered', 'received' => 'delivered',
            'error', 'failed', 'rejected' => 'failed',
            default => 'queued',
        };
    }

    /** Stabiele UUID-vorm uit een hash (idempotency-guid). */
    public static function uuidFromHash(string $hash): string
    {
        $hex = substr(str_pad($hash, 32, '0'), 0, 32);
        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-'
            . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-'
            . substr($hex, 20, 12);
    }

    /**
     * @param array<string, mixed>|null $body
     * @return array{status: int, body: array<string, mixed>}
     */
    private function curlRequest(string $method, string $url, ?array $body): array
    {
        $ch = curl_init($url);
        if ($ch === false) {
            throw new \RuntimeException('curl init mislukt');
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . (string) ($this->settings['api_key'] ?? ''),
                'Content-Type: application/json',
                'Accept: application/json',
            ],
        ]);
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, (string) json_encode($body ?? []));
        }
        $responseBody = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        unset($ch);
        if ($curlError !== '') {
            throw new \RuntimeException($curlError);
        }
        $decoded = json_decode(is_string($responseBody) ? $responseBody : '{}', true);
        return ['status' => $httpCode, 'body' => is_array($decoded) ? $decoded : []];
    }
}
