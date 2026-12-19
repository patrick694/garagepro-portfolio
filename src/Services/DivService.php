<?php

declare(strict_types=1);

namespace GaragePro\Services;

use GaragePro\Core\Database;
use GaragePro\Utils\Crypto;

/**
 * DivService — DIV (Dienst Inschrijving Voertuigen) integration service
 *
 * Belgische wetgeving:
 * - Elke garage met KBO-nummer moet zich registreren bij de DIV
 * - WebDIV portaal voor inschrijving/uitschrijving van voertuigen
 * - Verplicht voor overdracht van nummerplaten
 * - KB 20/07/2001 betreffende de inschrijving van voertuigen
 */
class DivService
{
    private \PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Get DIV settings (single-row config)
     */
    public function getSettings(): array
    {
        $row = Database::fetchOne('SELECT * FROM div_settings WHERE id = 1');

        if (!$row) {
            $this->db->exec("INSERT IGNORE INTO div_settings (id, enterprise_number, is_active) VALUES (1, '', 0)");
            return [
                'enterprise_number' => '',
                'webdiv_username' => '',
                'contact_email' => '',
                'is_active' => false,
                'auto_check' => true,
                'last_check' => null,
                'has_password' => false,
            ];
        }

        return [
            'enterprise_number' => $row['enterprise_number'] ?? '',
            'webdiv_username' => $row['webdiv_username'] ?? '',
            'has_password' => !empty($row['webdiv_password']),
            'contact_email' => $row['contact_email'] ?? '',
            'is_active' => (bool) ($row['is_active'] ?? false),
            'auto_check' => (bool) ($row['auto_check'] ?? true),
            'last_check' => $row['last_check'] ?? null,
        ];
    }

    /**
     * Update DIV settings
     */
    /** @var string[] */
    public const SETTINGS_FIELDS = [
        'enterprise_number',
        'webdiv_username',
        'webdiv_password',
        'contact_email',
        'is_active',
        'auto_check',
    ];

    public function updateSettings(array $data): bool
    {
        \GaragePro\Config\DemoMode::assertNotDemo('DIV');
        $allowed = self::SETTINGS_FIELDS;

        $sets = [];
        $params = [];

        foreach ($allowed as $field) {
            if (array_key_exists($field, $data)) {
                $value = $data[$field];

                if ($field === 'webdiv_password' && empty($value)) {
                    continue;
                }

                if ($field === 'enterprise_number' && !empty($value)) {
                    $value = preg_replace('/[^0-9]/', '', $value);
                    if (strlen($value) !== 10) {
                        throw new \InvalidArgumentException(
                            'Ongeldig ondernemingsnummer. Een Belgisch KBO-nummer heeft 10 cijfers.'
                        );
                    }
                }

                if ($field === 'webdiv_password') {
                    $value = Crypto::encrypt((string) $value);
                }

                if (in_array($field, ['is_active', 'auto_check'])) {
                    $value = $value ? 1 : 0;
                }

                $sets[] = "{$field} = :{$field}";
                $params[":{$field}"] = $value;
            }
        }

        if (empty($sets)) {
            return false;
        }

        $sql = 'UPDATE div_settings SET ' . implode(', ', $sets) . ' WHERE id = 1';
        $stmt = $this->db->prepare($sql);

        return $stmt->execute($params);
    }

    /**
     * Test DIV connection status
     * WebDIV has no public API — we validate configuration completeness
     */
    public function testConnection(): array
    {
        \GaragePro\Config\DemoMode::assertNotDemo('DIV');
        $settings = $this->getSettings();

        $issues = [];

        if (empty($settings['enterprise_number'])) {
            $issues[] = 'Ondernemingsnummer (KBO) is niet ingevuld';
        }

        if (empty($settings['webdiv_username'])) {
            $issues[] = 'WebDIV gebruikersnaam is niet ingevuld';
        }

        if (!$settings['has_password']) {
            $issues[] = 'WebDIV wachtwoord is niet ingevuld';
        }

        if (empty($issues)) {
            $this->db->exec("UPDATE div_settings SET last_check = NOW() WHERE id = 1");

            return [
                'success' => true,
                'message' => 'DIV configuratie is volledig. WebDIV portaal toegang kan getest worden via https://webdiv.mobilit.fgov.be',
                'portal_url' => 'https://webdiv.mobilit.fgov.be',
            ];
        }

        return [
            'success' => false,
            'message' => 'DIV configuratie is onvolledig',
            'issues' => $issues,
        ];
    }
}
