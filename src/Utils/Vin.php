<?php

declare(strict_types=1);

namespace GaragePro\Utils;

/**
 * Vin — chassisnummer (VIN) volgens ISO 3779.
 *
 * Kernveld van een voertuig: onderdelen opzoeken, Car-Pass,
 * garageregister, factuurvermelding en aankoop/verkoop hangen eraan.
 *
 * Formaat (hard, 422 bij overtreding):
 *  - exact 17 tekens, A-Z en 0-9, zonder I, O en Q (verwarring met
 *    1 en 0). Invoer wordt genormaliseerd: spaties/koppeltekens
 *    eruit, uppercase.
 *
 * Controlecijfer (positie 9, Noord-Amerikaanse check digit):
 *  - EU-voertuigen hebben vaak géén geldig NA-controlecijfer
 *    (positie 9 is daar een gewoon teken, bv. 'Z' bij VW).
 *    Daarom wordt een afwijkend controlecijfer NOOIT hard
 *    geweigerd; het wordt alleen als waarschuwing teruggegeven
 *    via vin_check_digit_valid / vin_warning in de API.
 */
final class Vin
{
    public const LENGTH = 17;

    /** Transliteratie ISO 3779 voor het controlecijfer. */
    private const VALUES = [
        'A' => 1, 'B' => 2, 'C' => 3, 'D' => 4, 'E' => 5, 'F' => 6,
        'G' => 7, 'H' => 8, 'J' => 1, 'K' => 2, 'L' => 3, 'M' => 4,
        'N' => 5, 'P' => 7, 'R' => 9, 'S' => 2, 'T' => 3, 'U' => 4,
        'V' => 5, 'W' => 6, 'X' => 7, 'Y' => 8, 'Z' => 9,
    ];

    /** Weging per positie (positie 9 = controlecijfer, gewicht 0). */
    private const WEIGHTS = [8, 7, 6, 5, 4, 3, 2, 10, 0, 9, 8, 7, 6, 5, 4, 3, 2];

    /**
     * Normaliseer invoer: trim, spaties en koppeltekens verwijderen,
     * uppercase. Leeg wordt null.
     */
    public static function normalize(mixed $value): ?string
    {
        if (!is_string($value) && !is_numeric($value)) {
            return null;
        }
        $vin = strtoupper((string) preg_replace('/[\s\-]+/', '', trim((string) $value)));
        return $vin === '' ? null : $vin;
    }

    /** Geldig ISO 3779-formaat (na normalisatie)? */
    public static function isValidFormat(mixed $value): bool
    {
        $vin = self::normalize($value);
        return $vin !== null
            && preg_match('/^[A-HJ-NPR-Z0-9]{17}$/', $vin) === 1;
    }

    /**
     * NL-foutmelding bij ongeldig formaat, null als geldig/leeg.
     * Leeg is hier geen fout: verplicht-heid beslist de caller
     * (bv. registerboek/verkoop), een gewoon voertuig mag zonder.
     */
    public static function errorMessage(mixed $value, string $label = 'Chassisnummer (VIN)'): ?string
    {
        if ($value !== null && !is_string($value) && !is_numeric($value)) {
            return "{$label} moet tekst zijn";
        }
        $vin = self::normalize($value);
        if ($vin === null) {
            return null;
        }
        if (strlen($vin) !== self::LENGTH) {
            return "{$label} moet exact 17 tekens zijn (nu " . strlen($vin) . ')';
        }
        if (preg_match('/[IOQ]/', $vin) === 1) {
            return "{$label} mag de letters I, O en Q niet bevatten (ISO 3779)";
        }
        if (preg_match('/^[A-Z0-9]{17}$/', $vin) !== 1) {
            return "{$label} mag alleen letters A-Z en cijfers bevatten (ISO 3779)";
        }
        return null;
    }

    /**
     * Noord-Amerikaans controlecijfer (positie 9) klopt?
     * Alleen zinvol bij geldig formaat; anders false.
     * Niet hard afdwingen voor EU-voertuigen (zie class-doc).
     */
    public static function checkDigitValid(mixed $value): bool
    {
        $vin = self::normalize($value);
        if ($vin === null || !self::isValidFormat($vin)) {
            return false;
        }
        $sum = 0;
        for ($i = 0; $i < self::LENGTH; $i++) {
            $char = $vin[$i];
            $digit = ctype_digit($char) ? (int) $char : self::VALUES[$char];
            $sum += $digit * self::WEIGHTS[$i];
        }
        $remainder = $sum % 11;
        $expected = $remainder === 10 ? 'X' : (string) $remainder;
        return $vin[8] === $expected;
    }

    /**
     * API-velden voor een rij met een vin-kolom:
     *  - vin genormaliseerd (of null)
     *  - vin_check_digit_valid: bool, of null zonder VIN
     *  - vin_warning: NL-waarschuwing of null (nooit een weigering)
     * De interne gegenereerde kolom vin_active lekt niet mee.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function decorate(array $row): array
    {
        unset($row['vin_active']);
        if (!array_key_exists('vin', $row)) {
            return $row;
        }
        $vin = self::normalize($row['vin']);
        $row['vin'] = $vin;
        if ($vin === null) {
            $row['vin_check_digit_valid'] = null;
            $row['vin_warning'] = null;
            return $row;
        }
        if (!self::isValidFormat($vin)) {
            $row['vin_check_digit_valid'] = false;
            $row['vin_warning'] = self::errorMessage($vin)
                ?? 'Chassisnummer (VIN) voldoet niet aan ISO 3779';
            return $row;
        }
        $valid = self::checkDigitValid($vin);
        $row['vin_check_digit_valid'] = $valid;
        $row['vin_warning'] = $valid ? null
            : 'Controlecijfer (positie 9) van het chassisnummer klopt niet; '
            . 'bij EU-voertuigen is dat vaak normaal, controleer het nummer extra.';
        return $row;
    }

    /**
     * Zoek een geldig chassisnummer in vrije tekst (bv. een
     * bankmededeling). Alleen een exact, formaat-geldig 17-teken
     * token telt; deelstrings of bijna-VINs leveren niets op.
     */
    public static function extractFromText(string $text): ?string
    {
        if (preg_match_all('/(?<![A-Z0-9])[A-Z0-9]{17}(?![A-Z0-9])/', strtoupper($text), $m) !== false) {
            foreach ($m[0] as $candidate) {
                if (self::isValidFormat($candidate)) {
                    return $candidate;
                }
            }
        }
        return null;
    }
}
