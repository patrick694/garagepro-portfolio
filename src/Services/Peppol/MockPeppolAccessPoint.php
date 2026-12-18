<?php

declare(strict_types=1);

namespace GaragePro\Services\Peppol;

use GaragePro\Services\BelgianInvoice;

/** Deterministische mock: geen netwerk, geen credentials. */
class MockPeppolAccessPoint implements PeppolAccessPoint
{
    public function sendUbl(string $ublXml, array $context): array
    {
        $documentId = 'mock-' . substr(hash('sha256', $ublXml), 0, 24);
        return [
            'success' => true,
            'document_id' => $documentId,
            'status' => 'sent',
        ];
    }

    public function status(string $documentId): array
    {
        if (!str_starts_with($documentId, 'mock-')) {
            return ['success' => false, 'error' => 'Onbekend mock-document'];
        }
        // Mock levert onmiddellijk af, zodat de volledige flow
        // queued → sent → delivered in de demo zichtbaar is.
        return ['success' => true, 'status' => 'delivered'];
    }

    public function lookupParticipant(string $vatNumber): array
    {
        $errors = BelgianInvoice::validateBelgianVat($vatNumber);
        $enterprise = BelgianInvoice::enterpriseNumber($vatNumber);
        return [
            'vat_number' => BelgianInvoice::normalizeVat($vatNumber),
            'format_valid' => $errors === [],
            'enterprise_number' => $enterprise,
            'endpoint_scheme' => $enterprise !== null ? UblInvoiceBuilder::SCHEME_BE_ENTERPRISE : null,
            'endpoint_id' => $enterprise,
            // Mock kan geen echte SMP-lookup doen: null = onbekend.
            // Een geldig BE-nummer is in België per definitie
            // Peppol-adresseerbaar via 0208 zodra de ontvanger bij
            // een Access Point geregistreerd is.
            'registered' => null,
            'source' => 'mock',
            'errors' => $errors,
        ];
    }
}
