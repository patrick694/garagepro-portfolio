-- Migration v11: Company settings table
CREATE TABLE IF NOT EXISTS company_settings (
    id INT UNSIGNED PRIMARY KEY DEFAULT 1,
    company_name VARCHAR(255) NOT NULL DEFAULT '',
    legal_form VARCHAR(100) NOT NULL DEFAULT '',
    address VARCHAR(255) NOT NULL DEFAULT '',
    postal_code VARCHAR(20) NOT NULL DEFAULT '',
    city VARCHAR(100) NOT NULL DEFAULT '',
    phone VARCHAR(50) NOT NULL DEFAULT '',
    email VARCHAR(255) NOT NULL DEFAULT '',
    vat_number VARCHAR(50) NOT NULL DEFAULT '',
    iban VARCHAR(50) NOT NULL DEFAULT '',
    website VARCHAR(255) NOT NULL DEFAULT '',
    logo_url VARCHAR(500) NOT NULL DEFAULT '',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_single_row CHECK (id = 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO company_settings (id, company_name, legal_form, address, postal_code, city, phone, email, vat_number, iban)
VALUES (1, 'GaragePro Demo', '', 'Demostraat 1', '9000', 'Gent',
        '+32 000 00 00 00', 'info@garagepro.local', 'BE 0000.000.000', 'BE00 0000 0000 0000')
ON DUPLICATE KEY UPDATE id = id;
