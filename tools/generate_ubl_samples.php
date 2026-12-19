<?php

declare(strict_types=1);

/**
 * Genereer fictieve Peppol-UBL-samples voor de Schematron/XSD-gate
 * (GP-066/GP-067): elk btw-regime, normaal 21/6/12, creditnota's en
 * een factuur met alleen een bestelbonnummer.
 *
 * Gebruik: php tools/generate_ubl_samples.php <output-dir>
 * Alleen fictieve demo-data; er wordt niets verzonden.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use GaragePro\Services\BelgianInvoice;
use GaragePro\Services\Peppol\UblInvoiceBuilder;

$outDir = $argv[1] ?? '';
if ($outDir === '') {
    fwrite(STDERR, "Gebruik: php tools/generate_ubl_samples.php <output-dir>\n");
    exit(2);
}
if (!is_dir($outDir) && !mkdir($outDir, 0777, true)) {
    fwrite(STDERR, "Kan output-dir niet maken: {$outDir}\n");
    exit(2);
}

$supplier = [
    'name' => 'Garage Demo BV',
    'street' => 'Voorbeeldstraat 1',
    'postal_code' => '9000',
    'city' => 'Gent',
    'country_code' => 'BE',
    'vat_number' => 'BE0123456749',
    'enterprise_number' => '0123456749',
    'iban' => 'BE68539007547034',
    'bic' => 'BBRUBEBB',
    'email' => 'info@garage-demo.example',
];
$customerBe = [
    'name' => 'Bakkerij Voorbeeld BV',
    'street' => 'Demolaan 2',
    'postal_code' => '2000',
    'city' => 'Antwerpen',
    'country_code' => 'BE',
    'vat_number' => 'BE0987654394',
    'enterprise_number' => '0987654394',
    'email' => 'boekhouding@voorbeeld.example',
];
$customerNl = [
    'name' => 'Voorbeeld Transport BV',
    'street' => 'Demoweg 3',
    'postal_code' => '1234 AB',
    'city' => 'Eindhoven',
    'country_code' => 'NL',
    'vat_number' => 'NL123456782B90',
    'enterprise_number' => '',
    'email' => 'administratie@voorbeeld.example',
];

$base = [
    'invoice_number' => 'F-2026-0101',
    'type' => 'factuur',
    'issue_date' => '2026-12-18',
    'due_date' => '2027-01-17',
    'service_date' => '2026-12-17',
    'structured_reference' => BelgianInvoice::structuredReference(101),
    'vat_regime' => 'standaard',
    'buyer_reference' => 'KLANTREF-42',
    'purchase_order_reference' => '',
    'original_invoice_number' => '',
    'notes' => null,
    'vin' => null,
];
$line = static fn(string $desc, float $price, float $rate, float $qty = 1): array => [
    'description' => $desc,
    'quantity' => $qty,
    'unit_price' => $price,
    'vat_percentage' => $rate,
];

/** @var array<string, array{0: array<string, mixed>, 1: array<int, array<string, mixed>>, 2: array<string, mixed>}> $samples */
$samples = [
    'standaard-21' => [
        $base,
        [$line('Onderhoudsbeurt', 100.0, 21)],
        $customerBe,
    ],
    'standaard-6-12-21' => [
        $base,
        [
            $line('Onderhoudsbeurt', 100.0, 21),
            $line('Band', 50.0, 6, 2),
            $line('Keuring voorbereiding', 40.0, 12),
        ],
        $customerBe,
    ],
    'alleen-bestelbon' => [
        array_merge($base, ['buyer_reference' => '', 'purchase_order_reference' => 'PO-2026-7781']),
        [$line('Onderhoudsbeurt', 100.0, 21)],
        $customerBe,
    ],
    'verlegging' => [
        array_merge($base, ['vat_regime' => 'verlegging', 'notes' => 'Werk in onderaanneming']),
        [$line('Dienst in onderaanneming', 100.0, 0)],
        $customerBe,
    ],
    'intracommunautair' => [
        array_merge($base, ['vat_regime' => 'intracommunautair']),
        [$line('Levering onderdelen', 100.0, 0)],
        $customerNl,
    ],
    'vrijgesteld' => [
        array_merge($base, ['vat_regime' => 'vrijgesteld']),
        [$line('Vrijgestelde dienst', 100.0, 0)],
        $customerBe,
    ],
    'margeregeling' => [
        array_merge($base, [
            'vat_regime' => 'margeregeling',
            'vin' => 'WVWZZZ1KZAW000001',
            'notes' => 'Verkoop gebruikte wagen',
        ]),
        [$line('Gebruikte wagen', 8500.0, 0)],
        $customerBe,
    ],
    'creditnota-standaard' => [
        array_merge($base, [
            'type' => 'creditnota',
            'invoice_number' => 'F-2026-0102',
            'original_invoice_number' => 'F-2026-0101',
        ]),
        [$line('Onderhoudsbeurt', 100.0, 21)],
        $customerBe,
    ],
    'creditnota-verlegging' => [
        array_merge($base, [
            'type' => 'creditnota',
            'invoice_number' => 'F-2026-0103',
            'original_invoice_number' => 'F-2026-0101',
            'vat_regime' => 'verlegging',
        ]),
        [$line('Dienst in onderaanneming', 100.0, 0)],
        $customerBe,
    ],
];

$builder = new UblInvoiceBuilder();
foreach ($samples as $name => [$invoice, $lines, $customer]) {
    $errors = $builder->validate($invoice, $lines, $supplier, $customer);
    if ($errors !== []) {
        fwrite(STDERR, "Sample {$name} faalt interne validatie: " . implode('; ', $errors) . "\n");
        exit(1);
    }
    $xml = $builder->build($invoice, $lines, $supplier, $customer);
    file_put_contents($outDir . '/' . $name . '.xml', $xml);
    echo "sample {$name}.xml\n";
}
