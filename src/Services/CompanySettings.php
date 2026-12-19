<?php

declare(strict_types=1);

namespace GaragePro\Services;

use GaragePro\Core\Database;

/**
 * Centrale lezer voor company_settings (id=1) met defaults.
 * Een lege/ontbrekende rij geeft defaults terug in plaats van 404/500,
 * zodat een verse installatie (of demo zonder seed-rij) blijft werken.
 * Ook de enige plek waar BTW-afronding en nummerformaten leven:
 * per lijn afronden (lineExcl en lineVat elk op 2 decimalen), daarna som.
 */
class CompanySettings
{
    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return [
            'company_name' => '',
            'legal_name' => '',
            'legal_form' => '',
            'address' => '',
            'postal_code' => '',
            'city' => '',
            'phone' => '',
            'email' => '',
            'website' => '',
            'vat_number' => '',
            'kbo_number' => '',
            'erkenning' => '',
            'iban' => '',
            'bic' => '',
            'invoice_footer' => '',
            'payment_note' => '',
            'default_vat_rate' => 21,
            'payment_days' => 30,
            'invoice_prefix' => 'F-',
            'workorder_prefix' => 'WO-',
            'labor_rate' => 60.0,
            'logo_url' => '',
            // Online boeken (v41); zelfde defaults als de
            // kolom-defaults in migration_v41/docker_init.
            'booking_enabled' => 1,
            'booking_open_time' => '08:00',
            'booking_close_time' => '17:00',
            'booking_slot_minutes' => 60,
            'booking_capacity_per_slot' => 2,
        ];
    }

    /** @return array<string, mixed> */
    public static function get(): array
    {
        $defaults = self::defaults();
        try {
            $row = Database::fetchOne('SELECT * FROM company_settings WHERE id = 1');
        } catch (\Throwable) {
            return $defaults;
        }
        if (!$row) {
            return $defaults;
        }
        foreach ($defaults as $key => $default) {
            if (!array_key_exists($key, $row) || $row[$key] === null) {
                continue;
            }
            if ($row[$key] === '' && !is_string($default)) {
                continue;
            }
            $defaults[$key] = $row[$key];
        }
        return $defaults;
    }

    public static function vatRate(): float
    {
        $rate = (float) self::get()['default_vat_rate'];
        return ($rate >= 0 && $rate <= 100) ? $rate : 21.0;
    }

    public static function paymentDays(): int
    {
        $days = (int) self::get()['payment_days'];
        return ($days >= 0 && $days <= 365) ? $days : 30;
    }

    public static function laborRate(): float
    {
        $rate = (float) (self::get()['labor_rate'] ?? 60);
        return $rate > 0 ? $rate : 60.0;
    }

    private static function prefix(string $key, string $fallback): string
    {
        $prefix = trim((string) (self::get()[$key] ?? ''));
        if ($prefix === '') {
            $prefix = $fallback;
        }
        // Canoniek formaat: PREFIX + jaar + '-' + volgnummer,
        // bv. F-2026-0101 / WO-2026-0101 (zoals de demo-seed).
        if (!str_ends_with($prefix, '-') && !str_ends_with($prefix, '/')) {
            $prefix .= '-';
        }
        return $prefix;
    }

    /**
     * Reeks-prefix van het lopende jaar, bv. F-2026- (GP-006).
     * Het volgnummer wordt pas bij uitgifte toegekend
     * (InvoiceService), niet meer bij aanmaak uit het factuur-id:
     * een verwijderd concept verbruikte anders een nummer en liet
     * een gat in de opeenvolgende nummering.
     */
    public static function invoiceNumberPrefix(): string
    {
        return self::prefix('invoice_prefix', 'F-') . date('Y') . '-';
    }

    /** Definitief factuurnummer voor volgnummer $sequence in de reeks. */
    public static function invoiceNumber(int $sequence): string
    {
        return self::invoiceNumberPrefix()
            . str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Aanduiding van een concept zonder definitief nummer
     * (GP-006). Uniek per factuur (invoice_number is NOT NULL
     * UNIQUE), maar bewust geen nummer uit de factuurreeks en
     * zonder OGM; pas bij uitgifte vervangen door het definitieve
     * nummer. Een offerte houdt deze aanduiding ook na versturen:
     * ze verbruikt geen factuurnummer.
     */
    public static function conceptNumber(int $invoiceId): string
    {
        return 'CONCEPT-' . $invoiceId;
    }

    public static function isConceptNumber(?string $number): bool
    {
        return $number !== null && str_starts_with($number, 'CONCEPT-');
    }

    public static function workorderNumberPrefix(): string
    {
        return self::prefix('workorder_prefix', 'WO-') . date('Y') . '-';
    }

    /**
     * Canonieke totalen uit lijnen: per lijn afronden, dan sommeren.
     * Alle factuurpaden (handmatig, vanuit werkorder, herberekening,
     * contract) gebruiken dit, zodat BTW overal identiek uitkomt.
     *
     * @param array<int, array<string, mixed>> $lines
     * @return array{subtotal: float, vat_amount: float, total: float}
     */
    public static function totalsFromLines(
        array $lines,
        ?float $defaultVat = null,
        string $vatRegime = 'standaard'
    ): array {
        $defaultVat ??= self::vatRate();
        $subtotal = 0.0;
        $vatTotal = 0.0;
        foreach ($lines as $line) {
            $lineExcl = round((float) ($line['quantity'] ?? 1) * (float) ($line['unit_price'] ?? 0), 2);
            $subtotal += $lineExcl;
            // GP-067: marge/vrijgesteld/verlegging/intracommunautair
            // vermelden geen btw; totalen volgen het regime, niet een
            // eventueel legacy-lijnpercentage.
            $rate = BelgianInvoice::effectiveVatRate(
                (float) ($line['vat_percentage'] ?? $defaultVat),
                $vatRegime
            );
            $vatTotal += round($lineExcl * $rate / 100, 2);
        }
        $subtotal = round($subtotal, 2);
        $vatTotal = round($vatTotal, 2);
        return [
            'subtotal' => $subtotal,
            'vat_amount' => $vatTotal,
            'total' => round($subtotal + $vatTotal, 2),
        ];
    }
}
