<?php

declare(strict_types=1);

namespace GaragePro\Services;

use GaragePro\Core\Database;

/**
 * ImportParserService — Parse PDF/XML/HTML facturen en zoek auto-suggesties.
 *
 * Extraheer uit ImportController zodat meerdere controllers dezelfde
 * parsers kunnen hergebruiken zonder herhaling.
 */
class ImportParserService
{
    /**
     * Parse een PDF-bestand via pdftotext.
     */
    public function parsePdf(string $path): array
    {
        $tmpFile = tempnam('/tmp', 'gp_pdf_');

        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $process = proc_open(['pdftotext', $path, $tmpFile], $descriptors, $pipes);

        if (!is_resource($process)) {
            return ['error' => 'pdftotext niet beschikbaar', 'type' => 'pdf'];
        }

        fclose($pipes[0]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        if ($exitCode !== 0 || !file_exists($tmpFile)) {
            return ['error' => 'pdftotext extractie mislukt', 'type' => 'pdf'];
        }

        $text = (string) file_get_contents($tmpFile);
        unlink($tmpFile);

        $result = ['type' => 'pdf', 'raw_text' => mb_substr($text, 0, 5000)];
        return array_merge($result, $this->extractInvoiceData($text));
    }

    /**
     * Dispatch XML naar UBL of generic parser.
     */
    public function parseXml(string $path): array
    {
        $content = (string) file_get_contents($path);
        if (str_contains($content, 'urn:oasis:names:specification:ubl') || str_contains($content, 'Invoice-2')) {
            return $this->parseUblXml($path);
        }
        return $this->parseGenericXml($content);
    }

    private function parseUblXml(string $path): array
    {
        $doc = new \DOMDocument();
        $doc->load($path, LIBXML_NONET);
        $xpath = new \DOMXPath($doc);
        $xpath->registerNamespace('ubl', 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2');
        $xpath->registerNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');
        $xpath->registerNamespace('cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');

        $getVal = function (string $expr) use ($xpath): ?string {
            $nodes = $xpath->query($expr);
            $node = ($nodes && $nodes->length > 0) ? $nodes->item(0) : null;
            return $node instanceof \DOMNode ? trim($node->textContent) : null;
        };

        $result = [
            'type'           => 'xml_ubl',
            'invoice_number' => $getVal('//cbc:ID'),
            'issue_date'     => $getVal('//cbc:IssueDate'),
            'due_date'       => $getVal('//cbc:DueDate'),
            'currency'       => $getVal('//cbc:DocumentCurrencyCode'),
        ];

        $result['supplier'] = [
            'name'       => $getVal('//cac:AccountingSupplierParty/cac:Party/cac:PartyName/cbc:Name'),
            'vat_number' => $getVal('//cac:AccountingSupplierParty/cac:Party/cac:PartyTaxScheme/cbc:CompanyID'),
            'street'     => $getVal('//cac:AccountingSupplierParty/cac:Party/cac:PostalAddress/cbc:StreetName'),
            'city'       => $getVal('//cac:AccountingSupplierParty/cac:Party/cac:PostalAddress/cbc:CityName'),
            'postal'     => $getVal('//cac:AccountingSupplierParty/cac:Party/cac:PostalAddress/cbc:PostalZone'),
            'country'    => $getVal('//cac:AccountingSupplierParty/cac:Party/cac:PostalAddress/cac:Country/cbc:IdentificationCode'),
        ];

        $result['customer'] = [
            'name'       => $getVal('//cac:AccountingCustomerParty/cac:Party/cac:PartyName/cbc:Name'),
            'vat_number' => $getVal('//cac:AccountingCustomerParty/cac:Party/cac:PartyTaxScheme/cbc:CompanyID'),
        ];

        $result['amounts'] = [
            'subtotal' => $getVal('//cac:LegalMonetaryTotal/cbc:LineExtensionAmount'),
            'tax'      => $getVal('//cac:TaxTotal/cbc:TaxAmount'),
            'total'    => $getVal('//cac:LegalMonetaryTotal/cbc:PayableAmount'),
        ];

        $lines = [];
        $lineNodes = $xpath->query('//cac:InvoiceLine');
        if ($lineNodes) {
            foreach ($lineNodes as $lineNode) {
                $lineXpath = new \DOMXPath($doc);
                $lineXpath->registerNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');
                $lineXpath->registerNamespace('cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');

                $getLineVal = function (string $expr) use ($lineXpath, $lineNode): ?string {
                    $nodes = $lineXpath->query(
                        $expr,
                        $lineNode instanceof \DOMNode ? $lineNode : null
                    );
                    $node = ($nodes && $nodes->length > 0) ? $nodes->item(0) : null;
                    return $node instanceof \DOMNode ? trim($node->textContent) : null;
                };

                $amount = (float)($getLineVal('cbc:LineExtensionAmount') ?? 0);
                if ($amount == 0) {
                    continue;
                }

                $lines[] = [
                    'line_id'     => $getLineVal('cbc:ID'),
                    'description' => $getLineVal('cac:Item/cbc:Name'),
                    'quantity'    => $getLineVal('cbc:InvoicedQuantity'),
                    'unit_price'  => $getLineVal('cac:Price/cbc:PriceAmount'),
                    'amount'      => $amount,
                ];
            }
        }
        $result['lines'] = $lines;

        return $result;
    }

    private function parseGenericXml(string $content): array
    {
        $result = ['type' => 'xml_generic', 'raw_text' => mb_substr($content, 0, 5000)];
        return array_merge($result, $this->extractInvoiceData($content));
    }

    /**
     * Parse HTML als platte tekst.
     */
    public function parseHtml(string $path): array
    {
        $content = (string) file_get_contents($path);
        // Tags door een spatie vervangen i.p.v. strip_tags: anders plakt
        // tekst van opeenvolgende elementen aan elkaar ('F-1Totaal').
        $content = (string) preg_replace(
            '#<(script|style)\b[^>]*>.*?</\1>#is',
            ' ',
            $content
        );
        $text = html_entity_decode(
            (string) preg_replace('/<[^>]+>/', ' ', $content),
            ENT_QUOTES,
            'UTF-8'
        );
        $text = preg_replace('/\s+/', ' ', $text);
        $result = ['type' => 'html', 'raw_text' => mb_substr($text, 0, 5000)];
        return array_merge($result, $this->extractInvoiceData($text));
    }

    /**
     * Extraheer factuurdata via regex (datum, bedragen, BTW, IBAN, nummerplaat, VIN).
     */
    public function extractInvoiceData(string $text): array
    {
        $data = [];

        $numberPattern = '/(?:factuurnummer|factuur\s*nr\.?|factuur\s*nummer'
            . '|invoice\s*(?:no\.?|nr\.?|number))\s*[:#.]?\s*'
            . '([A-Za-z0-9][A-Za-z0-9\-\.\/]{2,29})/iu';
        if (preg_match($numberPattern, $text, $m)) {
            $data['invoice_number'] = trim($m[1]);
        }
        if (preg_match('/(?:datum|date|factuurdatum)[:\s]*(\d{1,2}[\/-]\d{1,2}[\/-]\d{2,4})/i', $text, $m)) {
            $data['issue_date'] = $this->normalizeDateBE($m[1]);
        }
        if (preg_match('/(?:vervaldag|vervaldatum|due\s*date)[:\s]*(\d{1,2}[\/-]\d{1,2}[\/-]\d{2,4})/i', $text, $m)) {
            $data['due_date'] = $this->normalizeDateBE($m[1]);
        }
        if (preg_match_all('/BE\s?0?\d{3}[\.\s]?\d{3}[\.\s]?\d{3}/i', $text, $m)) {
            $data['vat_numbers'] = array_values(array_unique(array_map(
                fn($v) => strtoupper(preg_replace('/[\s.]/', '', $v)),
                $m[0]
            )));
        }
        $totalPattern = '/(?:\btotaal(?!\s*(?:excl|hors))|\btotal(?!\s*(?:excl|hors))'
            . '|bedrag\s*incl|te\s*betalen)[:\s.]*[^\d\n]*(\d[\d.,]*)/iu';
        if (preg_match($totalPattern, $text, $m)) {
            $data['total_amount'] = $this->parseAmount($m[1]);
        }
        if (preg_match('/(?:excl|subtotaal|netto|hors\s*tva)[:\s.]*[^\d\n]*(\d[\d.,]*)/iu', $text, $m)) {
            $data['subtotal'] = $this->parseAmount($m[1]);
        }
        $vatPattern = '/(?<!excl\.\s)(?<!excl\s)(?<!excl\.)'
            . '(?<!incl\.\s)(?<!incl\s)(?<!incl\.)'
            . '(?:btw|tva|vat)(?!\s*-?\s*(?:nummer|nr\b|number))'
            . '(?:\s*\(?\d+(?:[.,]\d+)?\s*%\)?)?[:\s]*[^\d\n]*(\d[\d.,]*)/iu';
        if (preg_match($vatPattern, $text, $m)) {
            $data['vat_amount'] = $this->parseAmount($m[1]);
        }
        if (preg_match('/([A-Z]{2}\d{2}\s?\d{4}\s?\d{4}\s?\d{4}(?:\s?\d{4})?)/i', $text, $m)) {
            $data['iban'] = strtoupper(preg_replace('/\s/', '', $m[1]));
        }
        if (preg_match('/\+{3}\d{3}\/\d{4}\/\d{5}\+{3}/', $text, $m)) {
            $data['structured_reference'] = $m[0];
        }
        if (preg_match('/\b(\d-[A-Z]{3}-\d{3})\b/i', $text, $m)) {
            $data['license_plate'] = strtoupper($m[1]);
        }
        if (preg_match('/\b([A-HJ-NPR-Z0-9]{17})\b/', $text, $m)) {
            $data['vin'] = $m[1];
        }

        return $data;
    }

    /**
     * Zoek bijpassende leveranciers en orders in de DB op basis van parsed data.
     */
    public function findSuggestions(array $parsed): array
    {
        $suggestions = ['suppliers' => [], 'orders' => []];

        if (!empty($parsed['vat_numbers'])) {
            foreach ($parsed['vat_numbers'] as $vat) {
                $clean = preg_replace('/[\s.\-]/', '', $vat);
                $found = Database::fetchAll(
                    "SELECT id, name, vat_number FROM suppliers
                     WHERE REPLACE(REPLACE(REPLACE(vat_number, ' ', ''), '.', ''), '-', '') = ? LIMIT 3",
                    [$clean]
                );
                foreach ($found as $s) {
                    $suggestions['suppliers'][] = $s;
                }
            }
        }

        $supplierName = $parsed['supplier']['name'] ?? null;
        if ($supplierName) {
            $found = Database::fetchAll(
                "SELECT id, name, vat_number FROM suppliers WHERE name LIKE ? LIMIT 3",
                ['%' . $supplierName . '%']
            );
            foreach ($found as $s) {
                $suggestions['suppliers'][] = $s;
            }
        }

        if (!empty($parsed['invoice_number'])) {
            $like = '%' . trim($parsed['invoice_number']) . '%';
            $found = Database::fetchAll(
                "SELECT id, order_number, supplier_id, status, total_price
                 FROM orders WHERE order_number LIKE ? OR supplier_reference LIKE ? LIMIT 5",
                [$like, $like]
            );
            $suggestions['orders'] = $found;
        }

        if (!empty($parsed['total_amount'])) {
            $found = Database::fetchAll(
                "SELECT id, order_number, supplier_id, status, total_price
                 FROM orders WHERE ABS(total_price - ?) < 0.02 LIMIT 5",
                [$parsed['total_amount']]
            );
            foreach ($found as $o) {
                $suggestions['orders'][] = $o;
            }
        }

        $ublTotal = $parsed['amounts']['total'] ?? null;
        if ($ublTotal && empty($parsed['total_amount'])) {
            $found = Database::fetchAll(
                "SELECT id, order_number, supplier_id, status, total_price
                 FROM orders WHERE ABS(total_price - ?) < 0.02 LIMIT 5",
                [(float)$ublTotal]
            );
            foreach ($found as $o) {
                $suggestions['orders'][] = $o;
            }
        }

        $dedup = function (array $items): array {
            $seen = [];
            $result = [];
            foreach ($items as $item) {
                if (!isset($seen[$item['id']])) {
                    $seen[$item['id']] = true;
                    $result[] = $item;
                }
            }
            return $result;
        };

        $suggestions['suppliers'] = $dedup($suggestions['suppliers']);
        $suggestions['orders']    = $dedup($suggestions['orders']);

        return $suggestions;
    }

    /**
     * Dispatch extension naar de juiste parser-methode.
     */
    public function parseByExtension(string $path, string $ext): array
    {
        return match ($ext) {
            'pdf'        => $this->parsePdf($path),
            'xml'        => $this->parseXml($path),
            'html','htm' => $this->parseHtml($path),
            default      => ['error' => 'Niet-ondersteund bestandstype: ' . $ext],
        };
    }

    private function normalizeDateBE(string $date): string
    {
        if (preg_match('#(\d{1,2})[/-](\d{1,2})[/-](\d{2,4})#', trim($date), $m)) {
            $year = (int)$m[3];
            if ($year < 100) {
                $year += 2000;
            }
            return sprintf('%04d-%02d-%02d', $year, (int)$m[2], (int)$m[1]);
        }
        return $date;
    }

    private function parseAmount(string $amount): float
    {
        $amount = trim($amount);
        if (str_contains($amount, ',')) {
            $amount = str_replace('.', '', $amount);
            $amount = str_replace(',', '.', $amount);
        }
        return round((float)$amount, 2);
    }
}
