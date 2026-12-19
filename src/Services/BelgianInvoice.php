<?php

declare(strict_types=1);

namespace GaragePro\Services;

/**
 * BelgianInvoice — pure helpers voor Belgische factuurverplichtingen.
 *
 * Geen DB/API: gestructureerde mededeling (OGM, mod97), EPC-betaal-QR
 * payload (EPC069-12), btw-/ondernemingsnummer-validatie, btw-uitsplitsing
 * per tarief, wettelijke vermeldingen per btw-regime en controle op
 * doorlopende nummering. Volledig unit-testbaar.
 */
class BelgianInvoice
{
    /** @var string[] */
    public const VAT_REGIMES = [
        'standaard', 'margeregeling', 'vrijgesteld', 'verlegging', 'intracommunautair',
    ];

    // ── Gestructureerde mededeling (OGM) ──────────────────────────────

    /**
     * Genereer +++XXX/XXXX/XXXXX+++ uit een numerieke basis (bv. factuur-id).
     * De laatste 2 cijfers zijn het mod97-controlegetal van de eerste 10
     * (0 wordt 97, conform de Belgische OGM-standaard).
     */
    public static function structuredReference(int $base): string
    {
        $digits = str_pad((string) abs($base), 10, '0', STR_PAD_LEFT);
        if (strlen($digits) > 10) {
            $digits = substr($digits, -10);
        }
        $mod = (int) $digits % 97;
        if ($mod === 0) {
            $mod = 97;
        }
        $full = $digits . str_pad((string) $mod, 2, '0', STR_PAD_LEFT);
        return '+++' . substr($full, 0, 3) . '/' . substr($full, 3, 4)
            . '/' . substr($full, 7, 5) . '+++';
    }

    /** Controleer formaat én mod97 van een gestructureerde mededeling. */
    public static function isValidStructuredReference(string $reference): bool
    {
        $digits = preg_replace('/\D/', '', $reference) ?? '';
        if (strlen($digits) !== 12) {
            return false;
        }
        $expected = (int) substr($digits, 0, 10) % 97;
        if ($expected === 0) {
            $expected = 97;
        }
        return $expected === (int) substr($digits, 10, 2);
    }

    /** Alleen de 12 cijfers (voor UBL PaymentID / EPC RF-veld). */
    public static function structuredReferenceDigits(string $reference): string
    {
        return preg_replace('/\D/', '', $reference) ?? '';
    }

    // ── EPC betaal-QR payload (EPC069-12, versie 002) ─────────────────

    /**
     * Bouw de EPC-QR payload. Er is geen QR-library in composer.json,
     * dus de frontend rendert de QR-afbeelding uit deze payload
     * (of toont de payload als tekst). Bedrag 0.01–999999999.99 EUR.
     *
     * @return array{payload: string, errors: string[]}
     */
    public static function epcPayload(
        string $beneficiaryName,
        string $iban,
        float $amount,
        string $structuredReference,
        string $bic = ''
    ): array {
        $errors = [];
        $name = mb_substr(trim($beneficiaryName), 0, 70);
        if ($name === '') {
            $errors[] = 'Naam begunstigde ontbreekt voor de EPC-betaal-QR';
        }
        $ibanClean = strtoupper(preg_replace('/\s+/', '', $iban) ?? '');
        if (!self::isValidIban($ibanClean)) {
            $errors[] = 'IBAN is ongeldig voor de EPC-betaal-QR';
        }
        if ($amount <= 0 || $amount > 999999999.99) {
            $errors[] = 'Bedrag voor de EPC-betaal-QR moet tussen 0,01 en 999.999.999,99 EUR liggen';
        }
        if (!self::isValidStructuredReference($structuredReference)) {
            $errors[] = 'Gestructureerde mededeling is ongeldig voor de EPC-betaal-QR';
        }
        if ($errors !== []) {
            return ['payload' => '', 'errors' => $errors];
        }
        $lines = [
            'BCD',
            '002',
            '1',
            'SCT',
            strtoupper(trim($bic)),
            $name,
            $ibanClean,
            'EUR' . number_format($amount, 2, '.', ''),
            '',
            self::structuredReferenceDigits($structuredReference),
        ];
        return ['payload' => implode("\n", $lines), 'errors' => []];
    }

    /** IBAN mod97-controle (ISO 13616). */
    public static function isValidIban(string $iban): bool
    {
        $iban = strtoupper(preg_replace('/\s+/', '', $iban) ?? '');
        if (preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/', $iban) !== 1) {
            return false;
        }
        $rearranged = substr($iban, 4) . substr($iban, 0, 4);
        $numeric = '';
        foreach (str_split($rearranged) as $char) {
            $numeric .= ctype_alpha($char) ? (string) (ord($char) - 55) : $char;
        }
        // Mod97 in stukken om overflow te vermijden.
        $remainder = 0;
        foreach (str_split($numeric, 7) as $chunk) {
            $remainder = (int) ((string) $remainder . $chunk) % 97;
        }
        return $remainder === 1;
    }

    // ── Btw- / ondernemingsnummer ─────────────────────────────────────

    /** Normaliseer: hoofdletters, geen spaties/punten/streepjes/slashes. */
    public static function normalizeVat(string $vat): string
    {
        return strtoupper(preg_replace('/[\s.\-\/]/', '', trim($vat)) ?? '');
    }

    /**
     * Belgisch btw-nummer: BE + 10 cijfers (eerste 0 of 1), laatste 2 =
     * 97 - (eerste 8 cijfers mod 97). Geeft NL-fouten terug; leeg = geldig.
     *
     * @return string[]
     */
    public static function validateBelgianVat(string $vat): array
    {
        $normalized = self::normalizeVat($vat);
        if ($normalized === '' || $normalized === '/') {
            return ['Btw-nummer ontbreekt'];
        }
        if (preg_match('/^BE([01]\d{9})$/', $normalized, $m) !== 1) {
            return ['Btw-nummer moet het formaat BE0xxx.xxx.xxx hebben (BE + 10 cijfers)'];
        }
        $digits = $m[1];
        $expected = 97 - ((int) substr($digits, 0, 8) % 97);
        if ($expected !== (int) substr($digits, 8, 2)) {
            return ['Btw-nummer is ongeldig: het controlegetal (mod97) klopt niet'];
        }
        return [];
    }

    public static function isValidBelgianVat(string $vat): bool
    {
        return self::validateBelgianVat($vat) === [];
    }

    /**
     * Ondernemingsnummer (10 cijfers) uit een BE-btw-nummer — dit is de
     * Peppol EndpointID met schemeID 0208. Null als niet afleidbaar.
     */
    public static function enterpriseNumber(string $vatOrNumber): ?string
    {
        $normalized = self::normalizeVat($vatOrNumber);
        if (preg_match('/^BE([01]\d{9})$/', $normalized, $m) === 1) {
            return $m[1];
        }
        if (preg_match('/^[01]\d{9}$/', $normalized) === 1) {
            return $normalized;
        }
        return null;
    }

    /** Landcode uit btw-prefix, of '' als onbekend. */
    public static function countryFromVat(string $vat): string
    {
        $normalized = self::normalizeVat($vat);
        if (preg_match('/^([A-Z]{2})\d/', $normalized, $m) === 1) {
            return $m[1];
        }
        return '';
    }

    // ── Btw-uitsplitsing per tarief ───────────────────────────────────

    /**
     * Maatstaf van heffing + btw-bedrag per tarief (per lijn afgerond,
     * zoals CompanySettings::totalsFromLines).
     *
     * @param array<int, array<string, mixed>> $lines
     * @return array<int, array{rate: float, taxable: float, vat: float, category: string}>
     */
    public static function taxBreakdown(array $lines, string $vatRegime = 'standaard'): array
    {
        $byKey = [];
        foreach ($lines as $line) {
            // GP-067: niet-standaard regimes tonen nooit btw op de
            // factuur. Een legacy-lijn met 21% onder verlegging/marge/
            // vrijgesteld/intracommunautair mag in breakdown/PDF/UBL
            // geen AE/E/K met 21% worden; validatie weigert zulke
            // lijnen, en de breakdown dwingt hier 0% af als tweede laag.
            $rate = self::effectiveVatRate((float) ($line['vat_percentage'] ?? 21), $vatRegime);
            $net = round((float) ($line['quantity'] ?? 1) * (float) ($line['unit_price'] ?? 0), 2);
            $category = self::taxCategory($rate, $vatRegime);
            $key = $category . ':' . number_format($rate, 2, '.', '');
            if (!isset($byKey[$key])) {
                $byKey[$key] = [
                    'rate' => $rate,
                    'taxable' => 0.0,
                    'vat' => 0.0,
                    'category' => $category,
                ];
            }
            $byKey[$key]['taxable'] = round($byKey[$key]['taxable'] + $net, 2);
            $byKey[$key]['vat'] = round($byKey[$key]['vat'] + round($net * $rate / 100, 2), 2);
        }
        $breakdown = array_values($byKey);
        usort(
            $breakdown,
            static fn(array $a, array $b): int =>
                [$a['rate'], $a['category']] <=> [$b['rate'], $b['category']]
        );
        return $breakdown;
    }

    /**
     * EN16931 btw-categoriecode (UNCL5305) per regime.
     * ⚖ Regime-keuze zelf blijft boekhouder-verificatie; de code
     * volgt de EN16931/Peppol-codelijst: verlegging=AE,
     * intracommunautair=K (niet AE), vrijgesteld=E en
     * margeregeling=E met VATEX-EU-F (geen eigen categorie; btw
     * wordt niet apart vermeld, categorie S met volledig bedrag
     * was fout).
     */
    public static function taxCategory(float $rate, string $vatRegime = 'standaard'): string
    {
        return match ($vatRegime) {
            'verlegging' => 'AE',
            'intracommunautair' => 'K',
            'vrijgesteld', 'margeregeling' => 'E',
            default => $rate > 0 ? 'S' : 'Z',
        };
    }

    /** VATEX-vrijstellingscode (BT-121) per regime, null = alleen tekst. */
    public static function exemptionReasonCode(string $vatRegime): ?string
    {
        return match ($vatRegime) {
            'verlegging' => 'VATEX-EU-AE',
            'intracommunautair' => 'VATEX-EU-IC',
            'margeregeling' => 'VATEX-EU-F',
            default => null,
        };
    }

    /** Effectief lijnpercentage: 0 zodra het regime geen btw toont. */
    public static function effectiveVatRate(float $rate, string $vatRegime = 'standaard'): float
    {
        return $vatRegime === 'standaard' ? $rate : 0.0;
    }

    /**
     * GP-067: regime x lijnen als één validatie. Lege array = ok.
     * Standaard: alleen Belgische tarieven 0/6/12/21. Elk ander
     * regime (marge/vrijgesteld/verlegging/intracommunautair):
     * elke lijn moet 0% zijn, anders belandt er bv. AE met 21%
     * in de UBL (BR-AE-05/BR-AE-09 fataal) of marge als S.
     *
     * @param array<int, array<string, mixed>> $lines
     * @return string[] NL-foutmeldingen
     */
    public static function regimeLineErrors(array $lines, string $vatRegime): array
    {
        if (!in_array($vatRegime, self::VAT_REGIMES, true)) {
            return ["Onbekend btw-regime '{$vatRegime}'"];
        }
        $errors = [];
        foreach ($lines as $i => $line) {
            $n = $i + 1;
            if (!is_numeric($line['vat_percentage'] ?? null)) {
                $errors[] = "Lijn {$n}: btw-tarief ontbreekt";
                continue;
            }
            $rate = (float) $line['vat_percentage'];
            if ($vatRegime === 'standaard') {
                if (!in_array($rate, [0.0, 6.0, 12.0, 21.0], true)) {
                    $errors[] = "Lijn {$n}: btw-tarief {$rate}% is geen Belgisch tarief (0, 6, 12 of 21)";
                }
            } elseif (abs($rate) > 0.0001) {
                $errors[] = "Lijn {$n}: btw-tarief moet 0% zijn bij regime "
                    . "'{$vatRegime}' (nu {$rate}%); er wordt geen btw "
                    . 'apart vermeld onder dit regime';
            }
        }
        return $errors;
    }

    // ── Wettelijke vermeldingen ───────────────────────────────────────

    /**
     * Verplichte vermeldingen per btw-regime (NL). Leeg bij standaard
     * tarief; de factuur toont deze regels letterlijk.
     *
     * @return string[]
     */
    public static function legalMentions(string $vatRegime): array
    {
        return match ($vatRegime) {
            'margeregeling' => [
                'Bijzondere regeling — gebruikte goederen. Btw berekend over de winstmarge; '
                . 'de btw is niet aftrekbaar (art. 58, §4 WBTW).',
            ],
            'vrijgesteld' => [
                'Vrijgesteld van btw (art. 44 WBTW).',
            ],
            'verlegging' => [
                'Btw verlegd — medecontractant (art. 20 KB nr. 1). '
                . 'De btw is verschuldigd door de afnemer.',
            ],
            'intracommunautair' => [
                'Intracommunautaire levering/dienst vrijgesteld van btw '
                . '(art. 39bis WBTW); btw verschuldigd in het land van bestemming.',
            ],
            default => [],
        };
    }

    // ── Doorlopende nummering ─────────────────────────────────────────

    /**
     * Controleer doorlopende nummering per reeks (bv. F-2026- en,
     * na een prefixwissel, FACT-2026-). Geeft ontbrekende
     * volgnummers over alle reeksen terug; concept-aanduidingen
     * (CONCEPT-<id>, GP-006) tellen nooit mee. Caller filtert
     * uitgegeven facturen.
     *
     * @param string[] $invoiceNumbers
     * @return array{series: string, count: int, gaps: int[], duplicates: string[]}
     */
    public static function numberingCheck(array $invoiceNumbers): array
    {
        $series = '';
        /** @var array<string, int[]> $bySeries */
        $bySeries = [];
        $seen = [];
        $duplicates = [];
        foreach ($invoiceNumbers as $number) {
            $number = trim($number);
            if (CompanySettings::isConceptNumber($number)) {
                continue;
            }
            if (isset($seen[$number])) {
                $duplicates[] = $number;
            }
            $seen[$number] = true;
            if (preg_match('/^(.*?)(\d+)$/', $number, $m) === 1) {
                $series = $series === '' ? $m[1] : $series;
                $bySeries[$m[1]][] = (int) $m[2];
            }
        }
        $gaps = [];
        foreach ($bySeries as $numbers) {
            if ($numbers === []) {
                continue;
            }
            $present = array_flip($numbers);
            for ($i = min($numbers); $i <= max($numbers); $i++) {
                if (!isset($present[$i])) {
                    $gaps[] = $i;
                }
            }
        }
        sort($gaps);
        return [
            'series' => $series,
            'count' => count($invoiceNumbers),
            'gaps' => $gaps,
            'duplicates' => array_values(array_unique($duplicates)),
        ];
    }

    /** Bewaartermijn: 10 jaar vanaf factuurdatum (boekhouding/btw). */
    public static function retainUntil(string $issueDate): string
    {
        $date = new \DateTimeImmutable($issueDate);
        return $date->modify('+10 years')->format('Y-m-d');
    }
}
