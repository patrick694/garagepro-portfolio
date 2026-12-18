<?php

declare(strict_types=1);

namespace GaragePro\Services\Peppol;

/**
 * Peppol Access Point adapter-contract.
 *
 * GaragePro praat nooit rechtstreeks met het Peppol-netwerk: een
 * gecertificeerd Access Point (bv. Storecove) doet de AS4-transmissie.
 * Zonder betaald account draait de MockAccessPoint: deterministisch,
 * geen netwerk, geschikt voor demo/test en als Peppol-first check
 * (formaat + checksum; echte SMP-lookup vereist een Access Point).
 */
interface PeppolAccessPoint
{
    /**
     * @param array<string, mixed> $context invoice_number, receiver_vat,
     *        receiver_endpoint (0208), storecove_payload (alleen Storecove)
     * @return array{success: bool, document_id?: string, status?: string,
     *               error?: string, payload?: array<string, mixed>,
     *               response?: array<string, mixed>}
     */
    public function sendUbl(string $ublXml, array $context): array;

    /**
     * @return array{success: bool, status?: string, error?: string,
     *               storecove_status?: string, response?: array<string, mixed>}
     *         status: queued|sent|delivered|failed
     */
    public function status(string $documentId): array;

    /**
     * Peppol-first check: kan deze ontvanger via Peppol bereikt worden?
     *
     * @return array{vat_number: string, format_valid: bool, enterprise_number: ?string,
     *               endpoint_scheme: ?string, endpoint_id: ?string,
     *               registered: ?bool, source: string, errors: string[]}
     */
    public function lookupParticipant(string $vatNumber): array;
}
