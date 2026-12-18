<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit\Services;

use GaragePro\Services\Invoice\InvoiceEmailRenderer;
use PHPUnit\Framework\TestCase;

/**
 * Factuur-e-mails: betaalgegevens alleen op een echte factuur,
 * klant-/bedrijfsgegevens altijd ge-escaped in de HTML-variant.
 */
class InvoiceEmailRendererTest extends TestCase
{
    /** @return array<string, mixed> */
    private function bedrijf(): array
    {
        return [
            'naam' => 'Garage Voorbeeld',
            'iban' => 'BE68 5390 0754 7034',
            'tel' => '012 34 56 78',
            'email' => 'info@voorbeeld.be',
            'website' => 'voorbeeld.be',
            'btw' => 'BE0123456789',
            'adres' => 'Straat 1',
            'postcode' => '1000',
            'stad' => 'Brussel',
        ];
    }

    /** @return array<string, mixed> */
    private function invoice(): array
    {
        return [
            'invoice_number' => 'F-2026-0101',
            'total' => 1234.2,
            'due_date' => '2026-02-04',
            'customer' => ['company_name' => 'Klant BV'],
        ];
    }

    public function testTextInvoiceHasPaymentDetails(): void
    {
        $r = new InvoiceEmailRenderer();
        $text = $r->buildEmailText($this->invoice(), $this->bedrijf(), 'Factuur', 'Bedankt!');
        self::assertStringContainsString('Beste Klant BV,', $text);
        self::assertStringContainsString('Bedankt!', $text);
        self::assertStringContainsString('Factuur F-2026-0101', $text);
        self::assertStringContainsString('1.234,20', $text);
        self::assertStringContainsString('Vervaldatum: 04/02/2026', $text);
        self::assertStringContainsString('BE68 5390 0754 7034', $text);
        self::assertStringContainsString('Met vermelding van: F-2026-0101', $text);
    }

    public function testQuoteAndCreditNoteHaveNoPaymentBlock(): void
    {
        $r = new InvoiceEmailRenderer();
        self::assertSame('Offerte', $r->getTypeLabel('offerte'));
        self::assertSame('Creditnota', $r->getTypeLabel('creditnota'));
        self::assertSame('Factuur', $r->getTypeLabel('factuur'));
        self::assertSame('Factuur', $r->getTypeLabel('onbekend'));

        foreach (['Offerte', 'Creditnota'] as $label) {
            $text = $r->buildEmailText($this->invoice(), $this->bedrijf(), $label, null);
            self::assertStringNotContainsString('BE68', $text, $label);
            self::assertStringNotContainsString('Vervaldatum', $text, $label);
            $html = $r->buildEmailHtml($this->invoice(), $this->bedrijf(), $label, null);
            self::assertStringNotContainsString('Betalingsgegevens', $html, $label);
        }
    }

    public function testHtmlEscapesCustomerCompanyAndMessage(): void
    {
        $r = new InvoiceEmailRenderer();
        $invoice = $this->invoice();
        $invoice['customer'] = ['company_name' => '<script>alert(1)</script>'];
        $bedrijf = $this->bedrijf();
        $bedrijf['naam'] = 'Garage <b>X</b>';
        $html = $r->buildEmailHtml($invoice, $bedrijf, 'Factuur', "Regel 1\n<img src=x>");

        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
        self::assertStringNotContainsString('Garage <b>X</b>', $html);
        self::assertStringContainsString('Regel 1<br', $html);
        self::assertStringNotContainsString('<img src=x>', $html);
        self::assertStringContainsString('Betalingsgegevens', $html);
        self::assertStringContainsString('&euro; 1.234,20', $html);
    }

    public function testCustomerDisplayNameFallbacks(): void
    {
        $r = new InvoiceEmailRenderer();
        self::assertSame('BV X', $r->getCustomerDisplayName(
            ['company_name' => 'BV X', 'first_name' => 'Jan', 'name' => 'Peeters']
        ));
        self::assertSame('Jan Peeters', $r->getCustomerDisplayName(
            ['first_name' => 'Jan', 'name' => 'Peeters']
        ));
        self::assertSame('Peeters', $r->getCustomerDisplayName(['name' => 'Peeters']));
        self::assertSame('Klant', $r->getCustomerDisplayName([]));
    }
}
