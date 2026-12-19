<?php

declare(strict_types=1);

namespace GaragePro\Utils;

/**
 * Csv — centrale CSV-celbouw voor alle exports.
 *
 * Neutraliseert spreadsheet-formule-injectie: een cel die (na
 * whitespace) begint met = + - @ of een tab/CR wordt door Excel/
 * Sheets als formule uitgevoerd zodra een gebruiker de export
 * opent. Zulke cellen krijgen een leidende apostrof (zichtbaar
 * als tekst). Echte getallen (ook negatief) blijven getallen.
 */
class Csv
{
    public static function neutralize(mixed $value): string
    {
        $text = is_array($value)
            ? (string) json_encode($value)
            : (string) ($value ?? '');
        $trimmed = ltrim($text, " \t\r\n");
        if ($trimmed === '' || is_numeric($trimmed)) {
            return $text;
        }
        if (str_contains("=+-@\t\r|%", $trimmed[0])) {
            return "'" . $text;
        }
        return $text;
    }

    /** Gequoteerde, geneutraliseerde cel. */
    public static function cell(mixed $value): string
    {
        return '"' . str_replace('"', '""', self::neutralize($value)) . '"';
    }

    /**
     * @param array<int, mixed> $values
     */
    public static function row(array $values): string
    {
        return implode(';', array_map(static fn(mixed $v): string => self::cell($v), $values));
    }
}
