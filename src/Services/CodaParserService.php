<?php

declare(strict_types=1);

namespace GaragePro\Services;

/**
 * CodaParserService — Parse CODA v2 bankafschriften (Febelfin standaard)
 *
 * Implementeert de volledige CODA v2 specificatie voor het parsen van
 * Belgische bankafschriften conform de Febelfin standaard.
 *
 * Record types:
 *  0 = Header
 *  1 = Oud saldo (opening balance)
 *  2 = Beweging (transaction details 0-3)
 *  3 = Informatie (details 0-3)
 *  4 = Vrije mededeling
 *  8 = Nieuw saldo (closing balance)
 *  9 = Trailer
 */
class CodaParserService
{
    private array $errors = [];
    private array $warnings = [];

    /**
     * Parse een volledig CODA bestand
     */
    public function parse(string $content): array
    {
        $this->errors = [];
        $this->warnings = [];

        $content = str_replace("\r\n", "\n", $content);
        $content = str_replace("\r", "\n", $content);
        $lines = explode("\n", $content);

        if (count($lines) < 4) {
            throw new \InvalidArgumentException('Ongeldig CODA bestand: te weinig regels');
        }

        $result = [
            'header' => null,
            'statements' => [],
            'trailer' => null,
            'errors' => [],
            'warnings' => [],
        ];

        $currentStatement = null;
        $currentTransaction = null;

        foreach ($lines as $lineNum => $line) {
            $line = rtrim($line);
            if (empty($line)) {
                continue;
            }

            $recordType = substr($line, 0, 1);

            switch ($recordType) {
                case '0':
                    $result['header'] = $this->parseHeader($line);
                    break;

                case '1':
                    if ($currentStatement !== null) {
                        $result['statements'][] = $currentStatement;
                    }
                    $currentStatement = $this->parseOldBalance($line);
                    $currentStatement['transactions'] = [];
                    $currentStatement['free_messages'] = [];
                    break;

                case '2':
                    $detail = substr($line, 1, 1);
                    if ($detail === '1') {
                        if ($currentTransaction !== null && $currentStatement !== null) {
                            $currentStatement['transactions'][] = $currentTransaction;
                        }
                        $currentTransaction = $this->parseMovementRecord21($line);
                    } elseif ($detail === '2') {
                        if ($currentTransaction !== null) {
                            $this->parseMovementRecord22($line, $currentTransaction);
                        }
                    } elseif ($detail === '3') {
                        if ($currentTransaction !== null) {
                            $this->parseMovementRecord23($line, $currentTransaction);
                        }
                    }
                    break;

                case '3':
                    $detail = substr($line, 1, 1);
                    if ($currentTransaction !== null) {
                        if ($detail === '1') {
                            $this->parseInfoRecord31($line, $currentTransaction);
                        } elseif ($detail === '2') {
                            $this->parseInfoRecord32($line, $currentTransaction);
                        } elseif ($detail === '3') {
                            $this->parseInfoRecord33($line, $currentTransaction);
                        }
                    }
                    break;

                case '4':
                    if ($currentStatement !== null) {
                        $msg = $this->parseFreeMessage($line);
                        if ($msg) {
                            $currentStatement['free_messages'][] = $msg;
                        }
                    }
                    break;

                case '8':
                    if ($currentTransaction !== null && $currentStatement !== null) {
                        $currentStatement['transactions'][] = $currentTransaction;
                        $currentTransaction = null;
                    }
                    if ($currentStatement !== null) {
                        $newBalance = $this->parseNewBalance($line);
                        $currentStatement = array_merge($currentStatement, $newBalance);
                    }
                    break;

                case '9':
                    $result['trailer'] = $this->parseTrailer($line);
                    break;

                default:
                    $this->warnings[] = "Onbekend recordtype '{$recordType}' op regel " . ($lineNum + 1);
                    break;
            }
        }

        if ($currentTransaction !== null && $currentStatement !== null) {
            $currentStatement['transactions'][] = $currentTransaction;
        }
        if ($currentStatement !== null) {
            $result['statements'][] = $currentStatement;
        }

        $result['errors'] = $this->errors;
        $result['warnings'] = $this->warnings;

        return $result;
    }

    private function parseHeader(string $line): array
    {
        return [
            'creation_date' => $this->parseDate(substr($line, 5, 6)),
            'bank_id'       => trim(substr($line, 11, 3)),
            'duplicate'     => substr($line, 16, 1) === 'D',
            'reference'     => trim(substr($line, 24, 10)),
            'addressee'     => trim(substr($line, 34, 26)),
            'bic'           => trim(substr($line, 60, 11)),
            'company_id'    => trim(substr($line, 71, 11)),
            'separator'     => substr($line, 127, 1),
        ];
    }

    private function parseOldBalance(string $line): array
    {
        $sign = substr($line, 42, 1);
        $amount = $this->parseAmount(substr($line, 43, 15));
        if ($sign === '1') {
            $amount = -$amount;
        }

        return [
            'account_structure'    => substr($line, 1, 1),
            'statement_number'     => ltrim(substr($line, 2, 3), '0') ?: '0',
            'sequence_number'      => trim(substr($line, 2, 3)),
            'account_number'       => trim(substr($line, 5, 37)),
            'opening_balance'      => $amount,
            'opening_date'         => $this->parseDate(substr($line, 58, 6)),
            'account_holder'       => trim(substr($line, 64, 26)),
            'account_description'  => trim(substr($line, 90, 35)),
            'statement_sequence'   => trim(substr($line, 125, 3)),
        ];
    }

    private function parseMovementRecord21(string $line): array
    {
        $sign = substr($line, 31, 1);
        $amount = $this->parseAmount(substr($line, 32, 15));
        if ($sign === '1') {
            $amount = -$amount;
        }

        $commType = substr($line, 61, 1);
        $communication = trim(substr($line, 62, 53));

        $structured = null;
        $ogmType = null;
        if ($commType === '1') {
            $parsed = $this->parseStructuredCommunication($communication);
            $structured = $parsed['formatted'];
            $ogmType = $parsed['type'];
            $communication = $parsed['raw'];
        }

        return [
            'sequence_number'    => trim(substr($line, 2, 4)),
            'detail_number'      => trim(substr($line, 6, 4)),
            'bank_reference'     => trim(substr($line, 10, 21)),
            'amount'             => $amount,
            'value_date'         => $this->parseDate(substr($line, 47, 6)),
            'transaction_type'   => trim(substr($line, 53, 2)),
            'transaction_family' => trim(substr($line, 55, 2)),
            'transaction_code'   => trim(substr($line, 57, 2)),
            'transaction_category' => trim(substr($line, 59, 3)),
            'type_description'   => $this->getTransactionTypeDescription(substr($line, 55, 2), substr($line, 57, 2)),
            'structured_communication' => $structured,
            'ogm_type'           => $ogmType,
            'communication'      => $communication,
            'communication_type' => $commType,
            'transaction_date'   => null,
            'counterparty_name'  => null,
            'counterparty_account' => null,
            'counterparty_bic'   => null,
            'info'               => [],
            'raw_line_21'        => $line,
        ];
    }

    private function parseMovementRecord22(string $line, array &$transaction): void
    {
        $comm = trim(substr($line, 10, 53));
        if (!empty($comm)) {
            $transaction['communication'] .= ' ' . $comm;
        }
        $counterpartyBic = trim(substr($line, 63, 11));
        if (!empty($counterpartyBic)) {
            $transaction['counterparty_bic'] = $counterpartyBic;
        }
        $cat = trim(substr($line, 74, 26));
        if (!empty($cat)) {
            $transaction['transaction_category_purpose'] = $cat;
        }
        $purpose = trim(substr($line, 100, 10));
        if (!empty($purpose)) {
            $transaction['purpose'] = $purpose;
        }
    }

    private function parseMovementRecord23(string $line, array &$transaction): void
    {
        $counterpartyAccount = trim(substr($line, 10, 37));
        if (!empty($counterpartyAccount)) {
            $transaction['counterparty_account'] = $counterpartyAccount;
        }
        $counterpartyName = trim(substr($line, 47, 35));
        if (!empty($counterpartyName)) {
            $transaction['counterparty_name'] = $counterpartyName;
        }
        $comm = trim(substr($line, 82, 43));
        if (!empty($comm)) {
            $transaction['communication'] .= ' ' . $comm;
        }
    }

    private function parseInfoRecord31(string $line, array &$transaction): void
    {
        $info = trim(substr($line, 40, 73));
        if (!empty($info)) {
            $transaction['info'][] = $info;
        }
    }

    private function parseInfoRecord32(string $line, array &$transaction): void
    {
        $info = trim(substr($line, 10, 105));
        if (!empty($info)) {
            $transaction['info'][] = $info;
        }
    }

    private function parseInfoRecord33(string $line, array &$transaction): void
    {
        $info = trim(substr($line, 10, 90));
        if (!empty($info)) {
            $transaction['info'][] = $info;
        }
    }

    private function parseFreeMessage(string $line): ?string
    {
        return trim(substr($line, 32, 80)) ?: null;
    }

    private function parseNewBalance(string $line): array
    {
        $sign = substr($line, 41, 1);
        $amount = $this->parseAmount(substr($line, 42, 15));
        if ($sign === '1') {
            $amount = -$amount;
        }

        return [
            'closing_balance' => $amount,
            'closing_date'    => $this->parseDate(substr($line, 57, 6)),
        ];
    }

    private function parseTrailer(string $line): array
    {
        $debit = $this->parseAmount(substr($line, 23, 15));
        $credit = $this->parseAmount(substr($line, 38, 15));

        return [
            'number_of_records' => (int) trim(substr($line, 16, 6)),
            'total_debit'       => $debit,
            'total_credit'      => $credit,
        ];
    }

    /**
     * Parse gestructureerde mededeling (OGM / BBA)
     * Belgisch formaat: +++XXX/XXXX/XXXXX+++
     */
    public function parseStructuredCommunication(string $raw): array
    {
        $cleaned = preg_replace('/[^0-9]/', '', $raw);
        $type = substr($cleaned, 0, 3);

        $result = [
            'type' => $type,
            'raw'  => $raw,
            'formatted' => null,
        ];

        if ($type === '101' || strlen($cleaned) >= 12) {
            $digits = substr($cleaned, -12);
            $base = substr($digits, 0, 10);
            $check = (int) substr($digits, 10, 2);
            $mod = (int) $base % 97;
            if ($mod === 0) {
                $mod = 97;
            }
            if ($mod === $check) {
                $result['formatted'] = '+++' . substr($digits, 0, 3) . '/' . substr($digits, 3, 4) . '/' . substr($digits, 7, 5) . '+++';
                $result['valid'] = true;
            } else {
                $result['formatted'] = $raw;
                $result['valid'] = false;
                $this->warnings[] = "OGM controle mislukt: {$raw}";
            }
        } else {
            $result['formatted'] = $raw;
        }

        return $result;
    }

    private function parseAmount(string $raw): float
    {
        $raw = trim($raw);
        if (empty($raw)) {
            return 0.0;
        }
        $clean = preg_replace('/[^0-9]/', '', $raw);
        if (empty($clean)) {
            return 0.0;
        }
        return (float) $clean / 1000;
    }

    private function parseDate(string $raw): ?string
    {
        $raw = trim($raw);
        if (empty($raw) || strlen($raw) < 6 || $raw === '000000') {
            return null;
        }
        $day = substr($raw, 0, 2);
        $month = substr($raw, 2, 2);
        $year = substr($raw, 4, 2);
        $fullYear = ((int) $year > 50) ? "19{$year}" : "20{$year}";
        return "{$fullYear}-{$month}-{$day}";
    }

    /**
     * Geef beschrijving voor CODA transactietype
     */
    public function getTransactionTypeDescription(string $family, string $code): string
    {
        $descriptions = [
            '01' => ['' => 'Domiciliering', '01' => 'Betaling factuur', '02' => 'Onbetaalde domiciliering', '03' => 'Terugbetaling', '05' => 'Betaalopdracht', '07' => 'Collectieve betaling', '17' => 'Financieel bericht', '50' => 'Creditering', '52' => 'Terugbetaling', '54' => 'Onbetaalde domiciliering', '60' => 'Niet-uitgevoerde domiciliering'],
            '03' => ['' => 'Cheques', '01' => 'Incasso cheque', '05' => 'Circulaire cheque', '52' => 'Niet-betaalde cheque'],
            '04' => ['' => 'Kaarten', '01' => 'Bancontact/Mister Cash', '02' => 'Maestro', '03' => 'Mastercard', '04' => 'Visa', '05' => 'AMEX', '07' => 'Tankkaart', '37' => 'Cashback', '50' => 'Creditering kaart'],
            '05' => ['' => 'Overschrijving', '01' => 'Overschrijving', '03' => 'Permanente opdracht', '05' => 'Interbancair', '37' => 'Kosten', '50' => 'Credit overschrijving', '52' => 'Niet-uitgevoerd'],
            '07' => ['' => 'Internationaal', '01' => 'SEPA overschrijving', '05' => 'Swift overschrijving', '50' => 'SEPA credit', '54' => 'Swift credit'],
            '09' => ['' => 'Kosten', '01' => 'Bankkosten', '05' => 'Diverse kosten', '19' => 'BTW', '25' => 'Rekeningkosten', '50' => 'Terugbetaling kosten'],
            '11' => ['' => 'Interesten', '01' => 'Creditrente', '03' => 'Debetrente'],
            '13' => ['' => 'Overschrijving buitenland', '01' => 'Overschrijving', '02' => 'Terugbetaling', '07' => 'Collectief', '50' => 'Creditering'],
            '30' => ['' => 'Diverse', '01' => 'Provisie effecten', '50' => 'Dividend'],
            '35' => ['' => 'Closing', '01' => 'Afsluiting'],
            '41' => ['' => 'Internationale kaarten', '01' => 'Buitenlands betaling', '07' => 'Buitenlands tankkaart', '50' => 'Creditering buitenland'],
            '43' => ['' => 'Buitenlandse cheques'],
            '47' => ['' => 'Deviezenhandel'],
            '80' => ['' => 'Speciale berichten'],
        ];

        $family = ltrim($family, '0') ?: '0';
        $familyPadded = str_pad($family, 2, '0', STR_PAD_LEFT);
        $code = ltrim($code, '0') ?: '';
        $codePadded = str_pad($code, 2, '0', STR_PAD_LEFT);

        if (isset($descriptions[$familyPadded][$codePadded])) {
            return $descriptions[$familyPadded][$codePadded];
        }
        if (isset($descriptions[$familyPadded][''])) {
            return $descriptions[$familyPadded][''];
        }
        return "Transactie {$familyPadded}/{$codePadded}";
    }

    public function isValidCodaFile(string $content): bool
    {
        $content = str_replace("\r\n", "\n", $content);
        $lines = explode("\n", trim($content));
        if (count($lines) < 4) {
            return false;
        }
        if (substr($lines[0], 0, 1) !== '0') {
            return false;
        }
        $lastNonEmpty = '';
        foreach (array_reverse($lines) as $l) {
            if (trim($l) !== '') {
                $lastNonEmpty = $l;
                break;
            }
        }
        if (substr($lastNonEmpty, 0, 1) !== '9') {
            return false;
        }
        return true;
    }

    public function getErrors(): array
    {
        return $this->errors;
    }
    public function getWarnings(): array
    {
        return $this->warnings;
    }
}
