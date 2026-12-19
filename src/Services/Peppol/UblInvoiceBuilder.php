<?php

declare(strict_types=1);

namespace GaragePro\Services\Peppol;

use GaragePro\Services\BelgianInvoice;
use GaragePro\Utils\Vin;

/**
 * UblInvoiceBuilder — Peppol BIS Billing 3.0 (UBL 2.1, EN 16931)
 * generatie, interne validatie en parsing van inkomende UBL.
 * Interne validatie is geen Schematron: de officiële CEN/Peppol-
 * Schematron + UBL-XSD draaien als CI-gate op gegenereerde samples
 * (tools/peppol_schematron_gate.py). Echte verzending vereist een
 * Access Point-account (GP-007, BLOCKED).
 *
 * Pure klasse (geen DB): de caller levert genormaliseerde arrays aan.
 *  - validate(): NL-foutenlijst met verplichte EN16931-velden
 *  - build():    Invoice (type 380) of CreditNote (type 381) XML
 *  - parse():    inkomende UBL (Invoice/CreditNote) naar array,
 *                XXE-veilig (geen externe entiteiten, geen netwerk)
 *
 * Belgische Peppol-identificatie: EndpointID schemeID="0208" met het
 * ondernemingsnummer (10 cijfers, zonder BE-prefix).
 *
 * Chassisnummer: als cbc:Note "Chassisnummer (VIN): ..." (BT-22,
 * invoice note). Bewust géén AdditionalDocumentReference: die is in
 * BIS Billing 3.0 bedoeld voor bijlagen/referentiedocumenten met
 * een DocumentTypeCode, en een VIN daarin zetten riskeert
 * schematron-afkeuring bij de ontvanger. Een Note is altijd geldig.
 */
class UblInvoiceBuilder
{
    public const CUSTOMIZATION_ID = 'urn:cen.eu:en16931:2017#compliant#'
        . 'urn:fdc:peppol.eu:2017:poacc:billing:3.0';
    public const PROFILE_ID = 'urn:fdc:peppol.eu:2017:poacc:billing:01:1.0';
    public const SCHEME_BE_ENTERPRISE = '0208';

    /**
     * EAS-schema voor een btw-nummer per land (Peppol-codelijst).
     * BE valt normaal terug op 0208 (ondernemingsnummer); 9925 is
     * BE:VAT als dat nummer ontbreekt.
     *
     * @var array<string, string>
     */
    private const VAT_EAS_SCHEMES = [
        'AT' => '9914', 'BE' => '9925', 'BG' => '9926', 'HR' => '9934',
        'CY' => '9928', 'CZ' => '9929', 'EE' => '9931', 'FI' => '0213',
        'FR' => '9957', 'DE' => '9930', 'GR' => '9933', 'HU' => '9910',
        'IE' => '9935', 'IT' => '9906', 'LV' => '9939', 'LT' => '9937',
        'LU' => '9938', 'MT' => '9943', 'NL' => '9944', 'PL' => '9945',
        'PT' => '9946', 'RO' => '9947', 'SK' => '9950', 'SI' => '9949',
        'ES' => '9920', 'SE' => '9955', 'GB' => '9932',
    ];

    /** @var string[] EU-lidstaten (ISO 3166-1 alpha-2, GR voor Griekenland). */
    private const EU_COUNTRIES = [
        'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR',
        'DE', 'GR', 'HU', 'IE', 'IT', 'LV', 'LT', 'LU', 'MT', 'NL',
        'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE',
    ];

    /**
     * Valideer de verplichte EN16931/BIS-velden. Lege array = geldig.
     *
     * @param array<string, mixed> $invoice sleutels: invoice_number, type
     *        (factuur|creditnota), issue_date, due_date, service_date,
     *        structured_reference, vat_regime, original_invoice_number,
     *        buyer_reference, purchase_order_reference,
     *        subtotal, vat_amount, total, notes
     * @param array<int, array<string, mixed>> $lines description, quantity,
     *        unit_price, vat_percentage
     * @param array<string, mixed> $supplier name, street, postal_code, city,
     *        country_code, vat_number, enterprise_number, iban, bic, email
     * @param array<string, mixed> $customer name, street, postal_code, city,
     *        country_code, vat_number, enterprise_number, email
     * @return string[] NL-foutmeldingen
     */
    public function validate(array $invoice, array $lines, array $supplier, array $customer): array
    {
        $errors = [];
        $type = (string) ($invoice['type'] ?? 'factuur');
        if (!in_array($type, ['factuur', 'creditnota'], true)) {
            $errors[] = 'Alleen een factuur of creditnota kan als Peppol UBL verstuurd worden';
        }
        if (trim((string) ($invoice['invoice_number'] ?? '')) === '') {
            $errors[] = 'Factuurnummer ontbreekt (verplicht, doorlopende nummering)';
        }
        if (
            \GaragePro\Services\CompanySettings::isConceptNumber(
                (string) ($invoice['invoice_number'] ?? '')
            )
        ) {
            $errors[] = 'Factuur heeft nog geen definitief nummer (concept); geef ze eerst uit';
        }
        if (trim((string) ($invoice['issue_date'] ?? '')) === '') {
            $errors[] = 'Factuurdatum ontbreekt';
        }
        if ($type === 'factuur' && trim((string) ($invoice['due_date'] ?? '')) === '') {
            $errors[] = 'Vervaldatum (betaaltermijn) ontbreekt';
        }
        if ($type === 'creditnota' && trim((string) ($invoice['original_invoice_number'] ?? '')) === '') {
            $errors[] = 'Creditnota moet verwijzen naar het oorspronkelijke factuurnummer';
        }
        $reference = (string) ($invoice['structured_reference'] ?? '');
        if ($reference !== '' && !BelgianInvoice::isValidStructuredReference($reference)) {
            $errors[] = 'Gestructureerde mededeling is ongeldig (mod97-controle mislukt)';
        }
        // GP-066 / PEPPOL-EN16931-R003 (fatal): buyer reference
        // (BT-10) of purchase order reference (BT-13) is verplicht.
        // De referentie komt van de klant; zonder referentie is de
        // UBL niet Peppol-verzendbaar en zegt validate dat nu ook,
        // in plaats van vals "ok" te melden.
        $buyerReference = trim((string) ($invoice['buyer_reference'] ?? ''));
        $orderReference = trim((string) ($invoice['purchase_order_reference'] ?? ''));
        if ($buyerReference === '' && $orderReference === '') {
            $errors[] = 'Klantreferentie of bestelbonnummer ontbreekt '
                . '(Peppol PEPPOL-EN16931-R003): vul de referentie in die '
                . 'de klant opgaf (bv. bestelbonnummer of kostenplaats)';
        }
        foreach (['Klantreferentie' => $buyerReference, 'Bestelbonnummer' => $orderReference] as $label => $value) {
            if (mb_strlen($value) > 100) {
                $errors[] = "{$label} is langer dan 100 tekens";
            }
        }
        if (
            !empty($invoice['vin'])
            && ($vinError = Vin::errorMessage($invoice['vin'])) !== null
        ) {
            $errors[] = $vinError;
        }

        // Leverancier (eigen bedrijf)
        if (trim((string) ($supplier['name'] ?? '')) === '') {
            $errors[] = 'Naam van de leverancier (eigen bedrijf) ontbreekt in de instellingen';
        }
        foreach (['street' => 'straat', 'postal_code' => 'postcode', 'city' => 'gemeente'] as $key => $label) {
            if (trim((string) ($supplier[$key] ?? '')) === '') {
                $errors[] = "Adres leverancier: {$label} ontbreekt in de instellingen";
            }
        }
        $supplierVatErrors = BelgianInvoice::validateBelgianVat((string) ($supplier['vat_number'] ?? ''));
        foreach ($supplierVatErrors as $e) {
            $errors[] = 'Leverancier: ' . lcfirst($e);
        }
        if (self::enterpriseFor($supplier) === null) {
            $errors[] = 'Ondernemingsnummer leverancier ontbreekt (Peppol scheme 0208)';
        }
        if ($type === 'factuur' && !BelgianInvoice::isValidIban((string) ($supplier['iban'] ?? ''))) {
            $errors[] = 'IBAN leverancier ontbreekt of is ongeldig (betaalgegevens verplicht)';
        }

        // Klant (afnemer): Peppol is B2B, btw-nummer verplicht.
        if (trim((string) ($customer['name'] ?? '')) === '') {
            $errors[] = 'Naam van de klant ontbreekt';
        }
        foreach (['street' => 'straat', 'postal_code' => 'postcode', 'city' => 'gemeente'] as $key => $label) {
            if (trim((string) ($customer[$key] ?? '')) === '') {
                $errors[] = "Adres klant: {$label} ontbreekt";
            }
        }
        $customerVat = (string) ($customer['vat_number'] ?? '');
        if (trim($customerVat) === '' || trim($customerVat) === '/') {
            $errors[] = 'Klant heeft geen btw-nummer: Peppol e-facturatie is alleen voor B2B';
        } elseif ((string) ($customer['country_code'] ?? 'BE') === 'BE') {
            foreach (BelgianInvoice::validateBelgianVat($customerVat) as $e) {
                $errors[] = 'Klant: ' . lcfirst($e);
            }
        }

        // GP-067: regime x lijnen. Verlegging met een 21%-lijn gaf
        // AE met 21% in de UBL (BR-AE-05/BR-AE-09 fataal); marge gaf
        // categorie S over het volledige bedrag. Nu weigert validate
        // dat vóór er een UBL gebouwd wordt.
        $regime = (string) ($invoice['vat_regime'] ?? 'standaard');
        foreach (BelgianInvoice::regimeLineErrors($lines, $regime) as $e) {
            $errors[] = $e;
        }
        if ($regime === 'intracommunautair') {
            // BR-IC-11/12: leverdatum/-periode en land van bestemming
            // zijn verplicht bij categorie K; een BE-klant is per
            // definitie geen intracommunautaire levering. ⚖ De
            // regime-keuze zelf blijft boekhouder-verificatie.
            if (trim((string) ($invoice['service_date'] ?? '')) === '') {
                $errors[] = 'Datum dienst/levering ontbreekt (verplicht bij '
                    . 'intracommunautaire levering, BR-IC-11)';
            }
            $customerCountry = strtoupper((string) ($customer['country_code'] ?? 'BE'));
            if ($customerCountry === 'BE') {
                $errors[] = 'Intracommunautair regime met een Belgische klant '
                    . 'kan niet: land van bestemming moet een andere EU-lidstaat zijn';
            } elseif (!in_array($customerCountry, self::EU_COUNTRIES, true)) {
                $errors[] = "Intracommunautair regime met klantland '{$customerCountry}' "
                    . 'kan niet: geen EU-lidstaat';
            }
        }

        if ($lines === []) {
            $errors[] = 'Factuur heeft geen lijnen';
        }
        foreach ($lines as $i => $line) {
            $n = $i + 1;
            if (trim((string) ($line['description'] ?? '')) === '') {
                $errors[] = "Lijn {$n}: omschrijving ontbreekt";
            }
            if (!is_numeric($line['quantity'] ?? null) || (float) $line['quantity'] === 0.0) {
                $errors[] = "Lijn {$n}: aantal ontbreekt of is 0";
            }
            if (!is_numeric($line['unit_price'] ?? null)) {
                $errors[] = "Lijn {$n}: eenheidsprijs excl. btw ontbreekt";
            }
            if (!is_numeric($line['vat_percentage'] ?? null)) {
                $errors[] = "Lijn {$n}: btw-tarief ontbreekt";
            }
        }
        return $errors;
    }

    /**
     * Bouw de UBL-XML. Caller valideert eerst met validate();
     * bij ongeldige data gooit build() een InvalidArgumentException
     * met alle NL-fouten, zodat er nooit een halve UBL vertrekt.
     *
     * @param array<string, mixed> $invoice
     * @param array<int, array<string, mixed>> $lines
     * @param array<string, mixed> $supplier
     * @param array<string, mixed> $customer
     */
    public function build(array $invoice, array $lines, array $supplier, array $customer): string
    {
        $errors = $this->validate($invoice, $lines, $supplier, $customer);
        if ($errors !== []) {
            throw new \InvalidArgumentException(implode('; ', $errors));
        }
        $isCredit = ($invoice['type'] ?? 'factuur') === 'creditnota';
        $regime = (string) ($invoice['vat_regime'] ?? 'standaard');
        $breakdown = BelgianInvoice::taxBreakdown($lines, $regime);
        $taxExclusive = round(array_sum(array_column($breakdown, 'taxable')), 2);
        $taxAmount = round(array_sum(array_column($breakdown, 'vat')), 2);
        $payable = round($taxExclusive + $taxAmount, 2);

        $doc = new \DOMDocument('1.0', 'UTF-8');
        $doc->formatOutput = true;
        $rootName = $isCredit ? 'CreditNote' : 'Invoice';
        $rootNs = $isCredit
            ? 'urn:oasis:names:specification:ubl:schema:xsd:CreditNote-2'
            : 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2';
        $root = $doc->createElementNS($rootNs, $rootName);
        $root->setAttribute(
            'xmlns:cac',
            'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2'
        );
        $root->setAttribute(
            'xmlns:cbc',
            'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2'
        );
        $doc->appendChild($root);

        $this->add($doc, $root, 'cbc:CustomizationID', self::CUSTOMIZATION_ID);
        $this->add($doc, $root, 'cbc:ProfileID', self::PROFILE_ID);
        $this->add($doc, $root, 'cbc:ID', (string) $invoice['invoice_number']);
        $this->add($doc, $root, 'cbc:IssueDate', (string) $invoice['issue_date']);
        if (!$isCredit && !empty($invoice['due_date'])) {
            $this->add($doc, $root, 'cbc:DueDate', (string) $invoice['due_date']);
        }
        $this->add($doc, $root, $isCredit ? 'cbc:CreditNoteTypeCode' : 'cbc:InvoiceTypeCode', $isCredit ? '381' : '380');
        // PEPPOL-EN16931-R002 (fatal): maximaal één document-Note.
        // Wettelijke vermelding, VIN en vrije notitie gaan daarom in
        // één Note; losse Notes werden afgekeurd zodra er twee van
        // de drie aanwezig waren.
        $noteParts = BelgianInvoice::legalMentions($regime);
        $vin = Vin::normalize($invoice['vin'] ?? null);
        if ($vin !== null) {
            $noteParts[] = 'Chassisnummer (VIN): ' . $vin;
        }
        if (!empty($invoice['notes'])) {
            $noteParts[] = trim((string) $invoice['notes']);
        }
        $noteParts = array_values(array_filter($noteParts, static fn(string $part): bool => $part !== ''));
        if ($noteParts !== []) {
            $this->add($doc, $root, 'cbc:Note', implode(' | ', $noteParts));
        }
        $this->add($doc, $root, 'cbc:DocumentCurrencyCode', 'EUR');
        $reference = (string) ($invoice['structured_reference'] ?? '');
        // GP-066: BT-10/BT-13 in UBL-volgorde (BuyerReference,
        // InvoicePeriod, OrderReference, BillingReference). De
        // gestructureerde mededeling (BT-83) staat alleen als
        // cac:PaymentMeans/cbc:PaymentID in de UBL; een root-
        // cbc:PaymentReference bestaat niet in UBL 2.1 en maakte
        // elke UBL XSD-ongeldig.
        $buyerReference = trim((string) ($invoice['buyer_reference'] ?? ''));
        if ($buyerReference !== '') {
            $this->add($doc, $root, 'cbc:BuyerReference', $buyerReference);
        }
        if (!empty($invoice['service_date'])) {
            $period = $this->add($doc, $root, 'cac:InvoicePeriod');
            $this->add($doc, $period, 'cbc:StartDate', (string) $invoice['service_date']);
            $this->add($doc, $period, 'cbc:EndDate', (string) $invoice['service_date']);
        }
        $orderReference = trim((string) ($invoice['purchase_order_reference'] ?? ''));
        if ($orderReference !== '') {
            $orderRef = $this->add($doc, $root, 'cac:OrderReference');
            $this->add($doc, $orderRef, 'cbc:ID', $orderReference);
        }
        if ($isCredit && !empty($invoice['original_invoice_number'])) {
            $billingRef = $this->add($doc, $root, 'cac:BillingReference');
            $docRef = $this->add($doc, $billingRef, 'cac:InvoiceDocumentReference');
            $this->add($doc, $docRef, 'cbc:ID', (string) $invoice['original_invoice_number']);
        }

        $this->addParty($doc, $root, 'cac:AccountingSupplierParty', $supplier);
        $this->addParty($doc, $root, 'cac:AccountingCustomerParty', $customer);

        if ($regime === 'intracommunautair') {
            // BR-IC-11/12: leverdatum (BT-72) + land van bestemming
            // (BT-80) expliciet in cac:Delivery, niet alleen af te
            // leiden uit het klantadres.
            $delivery = $this->add($doc, $root, 'cac:Delivery');
            if (!empty($invoice['service_date'])) {
                $this->add($doc, $delivery, 'cbc:ActualDeliveryDate', (string) $invoice['service_date']);
            }
            $location = $this->add($doc, $delivery, 'cac:DeliveryLocation');
            $address = $this->add($doc, $location, 'cac:Address');
            $countryEl = $this->add($doc, $address, 'cac:Country');
            $this->add(
                $doc,
                $countryEl,
                'cbc:IdentificationCode',
                strtoupper((string) ($customer['country_code'] ?? 'BE'))
            );
        }

        if (!$isCredit) {
            $means = $this->add($doc, $root, 'cac:PaymentMeans');
            $this->add($doc, $means, 'cbc:PaymentMeansCode', '30');
            if ($reference !== '') {
                $this->add($doc, $means, 'cbc:PaymentID', BelgianInvoice::structuredReferenceDigits($reference));
            }
            $account = $this->add($doc, $means, 'cac:PayeeFinancialAccount');
            $this->add($doc, $account, 'cbc:ID', strtoupper(preg_replace('/\s+/', '', (string) $supplier['iban']) ?? ''));
            $this->add($doc, $account, 'cbc:Name', (string) $supplier['name']);
            if (!empty($supplier['bic'])) {
                $branch = $this->add($doc, $account, 'cac:FinancialInstitutionBranch');
                $this->add($doc, $branch, 'cbc:ID', (string) $supplier['bic']);
            }
            if (!empty($invoice['due_date'])) {
                $terms = $this->add($doc, $root, 'cac:PaymentTerms');
                $this->add($doc, $terms, 'cbc:Note', 'Te betalen vóór ' . $invoice['due_date']
                    . ($reference !== '' ? ' met gestructureerde mededeling ' . $reference : ''));
            }
        }

        $taxTotal = $this->add($doc, $root, 'cac:TaxTotal');
        $this->addMoney($doc, $taxTotal, 'cbc:TaxAmount', $taxAmount);
        foreach ($breakdown as $sub) {
            $subtotal = $this->add($doc, $taxTotal, 'cac:TaxSubtotal');
            $this->addMoney($doc, $subtotal, 'cbc:TaxableAmount', (float) $sub['taxable']);
            $this->addMoney($doc, $subtotal, 'cbc:TaxAmount', (float) $sub['vat']);
            $category = $this->add($doc, $subtotal, 'cac:TaxCategory');
            $this->add($doc, $category, 'cbc:ID', (string) $sub['category']);
            $this->add($doc, $category, 'cbc:Percent', $this->num((float) $sub['rate']));
            // BR-AE-10/BR-E-10/BR-IC-10: vrijstellingscode (BT-121)
            // en/of -tekst (BT-120) verplicht bij AE/E/K. UBL-volgorde:
            // TaxExemptionReasonCode vóór TaxExemptionReason.
            if (in_array($sub['category'], ['AE', 'E', 'K'], true)) {
                $code = BelgianInvoice::exemptionReasonCode($regime);
                if ($code !== null) {
                    $this->add($doc, $category, 'cbc:TaxExemptionReasonCode', $code);
                }
                $mentions = BelgianInvoice::legalMentions($regime);
                if ($mentions !== []) {
                    $this->add($doc, $category, 'cbc:TaxExemptionReason', $mentions[0]);
                }
            }
            $scheme = $this->add($doc, $category, 'cac:TaxScheme');
            $this->add($doc, $scheme, 'cbc:ID', 'VAT');
        }

        $monetary = $this->add($doc, $root, 'cac:LegalMonetaryTotal');
        $this->addMoney($doc, $monetary, 'cbc:LineExtensionAmount', $taxExclusive);
        $this->addMoney($doc, $monetary, 'cbc:TaxExclusiveAmount', $taxExclusive);
        $this->addMoney($doc, $monetary, 'cbc:TaxInclusiveAmount', $payable);
        $this->addMoney($doc, $monetary, 'cbc:PayableAmount', $payable);

        foreach ($lines as $i => $line) {
            $lineEl = $this->add($doc, $root, $isCredit ? 'cac:CreditNoteLine' : 'cac:InvoiceLine');
            $this->add($doc, $lineEl, 'cbc:ID', (string) ($i + 1));
            $qty = $this->add(
                $doc,
                $lineEl,
                $isCredit ? 'cbc:CreditedQuantity' : 'cbc:InvoicedQuantity',
                $this->num((float) $line['quantity'])
            );
            $qty->setAttribute('unitCode', 'C62');
            $net = round((float) $line['quantity'] * (float) $line['unit_price'], 2);
            $this->addMoney($doc, $lineEl, 'cbc:LineExtensionAmount', $net);
            $item = $this->add($doc, $lineEl, 'cac:Item');
            $this->add($doc, $item, 'cbc:Name', (string) $line['description']);
            $category = $this->add($doc, $item, 'cac:ClassifiedTaxCategory');
            $rate = BelgianInvoice::effectiveVatRate((float) $line['vat_percentage'], $regime);
            $this->add($doc, $category, 'cbc:ID', BelgianInvoice::taxCategory($rate, $regime));
            $this->add($doc, $category, 'cbc:Percent', $this->num($rate));
            $scheme = $this->add($doc, $category, 'cac:TaxScheme');
            $this->add($doc, $scheme, 'cbc:ID', 'VAT');
            $price = $this->add($doc, $lineEl, 'cac:Price');
            $this->addMoney($doc, $price, 'cbc:PriceAmount', (float) $line['unit_price']);
        }

        return (string) $doc->saveXML();
    }

    /**
     * Parse inkomende UBL (leveranciersfactuur/creditnota).
     * XXE-veilig: LIBXML_NONET en geen entity-expansie.
     *
     * @return array{ok: bool, errors: string[], data: array<string, mixed>}
     */
    public function parse(string $xml): array
    {
        $errors = [];
        if (trim($xml) === '') {
            return ['ok' => false, 'errors' => ['Lege UBL XML ontvangen'], 'data' => []];
        }
        if (strlen($xml) > 2_000_000) {
            return ['ok' => false, 'errors' => ['UBL XML is groter dan 2 MB'], 'data' => []];
        }
        if (preg_match('/<!DOCTYPE[^>]*(\[|ENTITY)/i', $xml) === 1) {
            return ['ok' => false, 'errors' => ['UBL XML met DOCTYPE/ENTITY wordt geweigerd'], 'data' => []];
        }
        $previous = libxml_use_internal_errors(true);
        $doc = new \DOMDocument();
        $loaded = $doc->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (!$loaded || $doc->documentElement === null) {
            return ['ok' => false, 'errors' => ['UBL XML is niet welgevormd'], 'data' => []];
        }
        $root = $doc->documentElement;
        $type = match ($root->localName) {
            'Invoice' => 'factuur',
            'CreditNote' => 'creditnota',
            default => null,
        };
        if ($type === null) {
            return ['ok' => false, 'errors' => ['UBL root moet Invoice of CreditNote zijn'], 'data' => []];
        }
        $xpath = new \DOMXPath($doc);
        $xpath->registerNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');
        $xpath->registerNamespace('cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');
        $text = static function (string $query) use ($xpath): string {
            $nodes = $xpath->query($query);
            $node = $nodes !== false ? $nodes->item(0) : null;
            return $node instanceof \DOMNode ? trim($node->textContent) : '';
        };

        $data = [
            'type' => $type,
            'invoice_number' => $text('/*/cbc:ID'),
            'issue_date' => $text('/*/cbc:IssueDate'),
            'due_date' => $text('/*/cbc:DueDate'),
            'currency' => $text('/*/cbc:DocumentCurrencyCode') ?: 'EUR',
            'payment_reference' => $text('/*/cac:PaymentMeans/cbc:PaymentID')
                ?: $text('/*/cbc:PaymentReference'),
            'buyer_reference' => $text('/*/cbc:BuyerReference'),
            'purchase_order_reference' => $text('/*/cac:OrderReference/cbc:ID'),
            'supplier_name' => $text('/*/cac:AccountingSupplierParty/cac:Party/cac:PartyName/cbc:Name')
                ?: $text('/*/cac:AccountingSupplierParty/cac:Party/cac:PartyLegalEntity/cbc:RegistrationName'),
            'supplier_vat' => BelgianInvoice::normalizeVat(
                $text('/*/cac:AccountingSupplierParty/cac:Party/cac:PartyTaxScheme/cbc:CompanyID')
            ),
            'supplier_endpoint' => $text('/*/cac:AccountingSupplierParty/cac:Party/cbc:EndpointID'),
            'customer_name' => $text('/*/cac:AccountingCustomerParty/cac:Party/cac:PartyName/cbc:Name')
                ?: $text('/*/cac:AccountingCustomerParty/cac:Party/cac:PartyLegalEntity/cbc:RegistrationName'),
            'customer_vat' => BelgianInvoice::normalizeVat(
                $text('/*/cac:AccountingCustomerParty/cac:Party/cac:PartyTaxScheme/cbc:CompanyID')
            ),
            'iban' => $text('/*/cac:PaymentMeans/cac:PayeeFinancialAccount/cbc:ID'),
            'vin' => null,
            'tax_exclusive' => (float) $text('/*/cac:LegalMonetaryTotal/cbc:TaxExclusiveAmount'),
            'tax_amount' => (float) $text('/*/cac:TaxTotal/cbc:TaxAmount'),
            'payable' => (float) $text('/*/cac:LegalMonetaryTotal/cbc:PayableAmount'),
            'lines' => [],
        ];
        $lineNodes = $xpath->query('/*/cac:InvoiceLine | /*/cac:CreditNoteLine');
        if ($lineNodes !== false) {
            foreach ($lineNodes as $lineNode) {
                if (!$lineNode instanceof \DOMNode) {
                    continue;
                }
                $q = static function (string $query) use ($xpath, $lineNode): string {
                    $nodes = $xpath->query($query, $lineNode);
                    $node = $nodes !== false ? $nodes->item(0) : null;
                    return $node instanceof \DOMNode ? trim($node->textContent) : '';
                };
                $data['lines'][] = [
                    'description' => $q('cac:Item/cbc:Name'),
                    'quantity' => (float) ($q('cbc:InvoicedQuantity') ?: $q('cbc:CreditedQuantity') ?: '1'),
                    'unit_price' => (float) $q('cac:Price/cbc:PriceAmount'),
                    'vat_percentage' => (float) $q('cac:Item/cac:ClassifiedTaxCategory/cbc:Percent'),
                    'line_amount' => (float) $q('cbc:LineExtensionAmount'),
                ];
            }
        }

        if ($data['invoice_number'] === '') {
            $errors[] = 'Inkomende UBL: factuurnummer (cbc:ID) ontbreekt';
        }
        if ($data['issue_date'] === '') {
            $errors[] = 'Inkomende UBL: factuurdatum (cbc:IssueDate) ontbreekt';
        }
        if ($data['supplier_name'] === '') {
            $errors[] = 'Inkomende UBL: leveranciersnaam ontbreekt';
        }
        if ($data['supplier_vat'] === '' && $data['supplier_endpoint'] === '') {
            $errors[] = 'Inkomende UBL: btw-nummer/endpoint van de leverancier ontbreekt';
        }
        if ($data['lines'] === []) {
            $errors[] = 'Inkomende UBL: geen factuurlijnen gevonden';
        }
        if ($data['currency'] !== 'EUR') {
            $errors[] = 'Inkomende UBL: alleen EUR wordt ondersteund';
        }
        // Chassisnummer uit een Note "Chassisnummer (VIN): ..." van
        // de leverancier, alleen als het formaat klopt.
        $noteNodes = $xpath->query('/*/cbc:Note');
        if ($noteNodes !== false) {
            foreach ($noteNodes as $noteNode) {
                $noteText = (string) $noteNode->nodeValue;
                $candidate = Vin::extractFromText($noteText);
                if ($candidate !== null && stripos($noteText, 'chassis') !== false) {
                    $data['vin'] = $candidate;
                    break;
                }
            }
        }
        // Idempotentie-sleutel: leverancier (btw of endpoint) + nummer.
        $data['supplier_key'] = $data['supplier_vat'] !== ''
            ? $data['supplier_vat'] : '0208:' . $data['supplier_endpoint'];

        return ['ok' => $errors === [], 'errors' => $errors, 'data' => $data];
    }

    /**
     * Ondernemingsnummer (0208) van een partij: expliciet nummer eerst,
     * anders afgeleid uit het btw-nummer. Lege string telt als ontbrekend
     * (instellingen leveren '' voor een niet-ingevuld KBO-veld).
     *
     * @param array<string, mixed> $party
     */
    private static function enterpriseFor(array $party): ?string
    {
        $explicit = trim((string) ($party['enterprise_number'] ?? ''));
        if ($explicit !== '') {
            return BelgianInvoice::enterpriseNumber($explicit);
        }
        return BelgianInvoice::enterpriseNumber((string) ($party['vat_number'] ?? ''));
    }

    /** @param array<string, mixed> $party */
    private function addParty(\DOMDocument $doc, \DOMElement $root, string $wrapper, array $party): void
    {
        $wrapperEl = $this->add($doc, $root, $wrapper);
        $partyEl = $this->add($doc, $wrapperEl, 'cac:Party');
        $enterprise = self::enterpriseFor($party);
        $country = strtoupper((string) ($party['country_code'] ?? 'BE'));
        if ($enterprise !== null && $country === 'BE') {
            $endpoint = $this->add($doc, $partyEl, 'cbc:EndpointID', $enterprise);
            $endpoint->setAttribute('schemeID', self::SCHEME_BE_ENTERPRISE);
        } elseif (!empty($party['vat_number'])) {
            // EAS-code van het btw-nummer per land. Hier stond vast
            // '9932', maar dat is GB:VAT — een NL/DE/FR-klant kreeg
            // dus een Brits endpoint-schema. Onbekend land: geen
            // endpoint in plaats van een fout schema (validate()
            // meldt dat als fout, zie GP-066).
            $scheme = self::VAT_EAS_SCHEMES[$country] ?? null;
            if ($scheme !== null) {
                $endpoint = $this->add(
                    $doc,
                    $partyEl,
                    'cbc:EndpointID',
                    BelgianInvoice::normalizeVat((string) $party['vat_number'])
                );
                $endpoint->setAttribute('schemeID', $scheme);
            }
        }
        $partyName = $this->add($doc, $partyEl, 'cac:PartyName');
        $this->add($doc, $partyName, 'cbc:Name', (string) $party['name']);
        $address = $this->add($doc, $partyEl, 'cac:PostalAddress');
        $this->add($doc, $address, 'cbc:StreetName', (string) ($party['street'] ?? ''));
        $this->add($doc, $address, 'cbc:CityName', (string) ($party['city'] ?? ''));
        $this->add($doc, $address, 'cbc:PostalZone', (string) ($party['postal_code'] ?? ''));
        $countryEl = $this->add($doc, $address, 'cac:Country');
        $this->add($doc, $countryEl, 'cbc:IdentificationCode', $country);
        if (!empty($party['vat_number'])) {
            $taxScheme = $this->add($doc, $partyEl, 'cac:PartyTaxScheme');
            $this->add($doc, $taxScheme, 'cbc:CompanyID', BelgianInvoice::normalizeVat((string) $party['vat_number']));
            $scheme = $this->add($doc, $taxScheme, 'cac:TaxScheme');
            $this->add($doc, $scheme, 'cbc:ID', 'VAT');
        }
        $legal = $this->add($doc, $partyEl, 'cac:PartyLegalEntity');
        $this->add($doc, $legal, 'cbc:RegistrationName', (string) $party['name']);
        if ($enterprise !== null && $country === 'BE') {
            $companyId = $this->add($doc, $legal, 'cbc:CompanyID', $enterprise);
            $companyId->setAttribute('schemeID', self::SCHEME_BE_ENTERPRISE);
        }
        if (!empty($party['email'])) {
            $contact = $this->add($doc, $partyEl, 'cac:Contact');
            $this->add($doc, $contact, 'cbc:ElectronicMail', (string) $party['email']);
        }
    }

    private function add(\DOMDocument $doc, \DOMElement $parent, string $name, ?string $value = null): \DOMElement
    {
        $element = $doc->createElement($name);
        if ($value !== null) {
            $element->appendChild($doc->createTextNode($value));
        }
        $parent->appendChild($element);
        return $element;
    }

    private function addMoney(\DOMDocument $doc, \DOMElement $parent, string $name, float $amount): void
    {
        $element = $this->add($doc, $parent, $name, number_format($amount, 2, '.', ''));
        $element->setAttribute('currencyID', 'EUR');
    }

    private function num(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.') ?: '0';
    }
}
