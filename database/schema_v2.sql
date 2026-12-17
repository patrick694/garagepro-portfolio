SET FOREIGN_KEY_CHECKS=0;
/**
 * GARAGEPRO Database Schema — V2 (Leveranciers & Bestellingen uitgebreid)
 * MariaDB 10.x
 * Charset: utf8mb4
 * Collation: utf8mb4_unicode_ci
 *
 * Dit schema vervangt het bestaande. Gebruik schema_migration_v2.sql
 * als je bestaande data wilt behouden.
 */

-- Create database
CREATE DATABASE IF NOT EXISTS garagepro CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE garagepro;

-- ============================================================================
-- USERS
-- ============================================================================

CREATE TABLE IF NOT EXISTS users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    email VARCHAR(255) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    name VARCHAR(255) NOT NULL,
    role ENUM('admin', 'monteur', 'receptie', 'boekhouding') DEFAULT 'monteur',
    is_active BOOLEAN DEFAULT 1,
    last_login TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_email (email),
    INDEX idx_role (role),
    INDEX idx_is_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- CUSTOMERS
-- ============================================================================

CREATE TABLE IF NOT EXISTS customers (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(255) NOT NULL,
    email VARCHAR(255),
    phone VARCHAR(20),
    address VARCHAR(255),
    city VARCHAR(100),
    postal_code VARCHAR(20),
    country VARCHAR(100) DEFAULT 'België',
    vat_number VARCHAR(50),
    is_active BOOLEAN DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_name (name),
    INDEX idx_email (email),
    INDEX idx_is_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- VEHICLES
-- ============================================================================

CREATE TABLE IF NOT EXISTS vehicles (
    id INT PRIMARY KEY AUTO_INCREMENT,
    customer_id INT,
    license_plate VARCHAR(20) NOT NULL,
    vin VARCHAR(17),
    make VARCHAR(100),
    model VARCHAR(100),
    year INT,
    fuel_type ENUM('benzine', 'diesel', 'elektrisch', 'hybride', 'lpg') DEFAULT 'benzine',
    mileage INT DEFAULT 0,
    color VARCHAR(50),
    notes LONGTEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
    INDEX idx_license_plate (license_plate),
    INDEX idx_customer_id (customer_id),
    INDEX idx_vin (vin)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SUPPLIERS (LEVERANCIERS) — UITGEBREID
-- ============================================================================

CREATE TABLE IF NOT EXISTS suppliers (
    id INT PRIMARY KEY AUTO_INCREMENT,
    supplier_number VARCHAR(20) NOT NULL UNIQUE COMMENT 'Leverancierscode (L-0234)',
    name VARCHAR(255) NOT NULL,
    contact_person VARCHAR(255),
    email VARCHAR(255) NOT NULL,
    email_invoicing VARCHAR(255) COMMENT 'E-mail voor facturatie',
    email_orders VARCHAR(255) COMMENT 'E-mail voor bestellingen',
    phone VARCHAR(20),
    phone2 VARCHAR(20) COMMENT 'Tweede telefoonnummer',
    mobile VARCHAR(20) COMMENT 'GSM-nummer',
    website VARCHAR(255),
    address VARCHAR(255),
    postal_code VARCHAR(20),
    city VARCHAR(100),
    country VARCHAR(100) DEFAULT 'België',
    language VARCHAR(20) DEFAULT 'Nederlands' COMMENT 'Taalvoorkeur communicatie',
    vat_number VARCHAR(50) COMMENT 'BTW-nummer',
    vat_percentage DECIMAL(5,2) DEFAULT 21.00 COMMENT 'BTW percentage',
    customer_number VARCHAR(100) COMMENT 'Ons klantnummer bij leverancier',
    iban VARCHAR(34) COMMENT 'Rekeningnummer (IBAN)',
    category ENUM('onderdelen', 'elektronica', 'banden', 'olie_vloeistoffen', 'carrosserie', 'gereedschap', 'diensten', 'overig') DEFAULT 'onderdelen',
    result_account VARCHAR(100) COMMENT 'Resultatenrekening aankoop',
    hide_prices_on_order BOOLEAN DEFAULT 0 COMMENT 'Prijzen op bestelbon verbergen',
    avg_delivery_days INT DEFAULT 3 COMMENT 'Gemiddelde levertijd in werkdagen',
    payment_terms INT DEFAULT 30 COMMENT 'Betalingstermijn in dagen',
    minimum_order_amount DECIMAL(10,2) DEFAULT 0.00 COMMENT 'Minimum bestelbedrag in EUR',
    status ENUM('actief', 'inactief', 'geblokkeerd') DEFAULT 'actief',
    notes LONGTEXT COMMENT 'Memo / interne opmerkingen',
    is_active BOOLEAN DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_name (name),
    INDEX idx_category (category),
    INDEX idx_status (status),
    INDEX idx_is_active (is_active),
    INDEX idx_supplier_number (supplier_number),
    INDEX idx_vat_number (vat_number)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SUPPLIER CREDENTIALS (API-KOPPELINGEN)
-- ============================================================================

CREATE TABLE IF NOT EXISTS supplier_credentials (
    id INT PRIMARY KEY AUTO_INCREMENT,
    supplier_id INT NOT NULL UNIQUE,
    api_key VARCHAR(512),
    api_endpoint VARCHAR(255),
    portal_url VARCHAR(255) COMMENT 'URL leveranciersportaal',
    username VARCHAR(255),
    password VARCHAR(512),
    auth_token VARCHAR(1024),
    token_expires_at TIMESTAMP NULL,
    is_active BOOLEAN DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE CASCADE,
    INDEX idx_supplier_id (supplier_id),
    INDEX idx_is_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SUPPLIER CONTACTS (EXTRA CONTACTPERSONEN)
-- ============================================================================

CREATE TABLE IF NOT EXISTS supplier_contacts (
    id INT PRIMARY KEY AUTO_INCREMENT,
    supplier_id INT NOT NULL,
    name VARCHAR(255) NOT NULL,
    function_title VARCHAR(100),
    email VARCHAR(255),
    phone VARCHAR(20),
    mobile VARCHAR(20),
    is_primary BOOLEAN DEFAULT 0,
    notes VARCHAR(500),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE CASCADE,
    INDEX idx_supplier_id (supplier_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- WORKORDERS (WERKORDERS)
-- ============================================================================

CREATE TABLE IF NOT EXISTS workorders (
    id INT PRIMARY KEY AUTO_INCREMENT,
    workorder_number VARCHAR(30) NOT NULL UNIQUE COMMENT 'WO-2026-0001',
    customer_id INT NOT NULL,
    vehicle_id INT,
    description LONGTEXT,
    status ENUM('OPEN', 'IN_PROGRESS', 'WAITING_PARTS', 'WAITING_APPROVAL', 'COMPLETED', 'INVOICED', 'CANCELLED') DEFAULT 'OPEN',
    priority ENUM('LOW', 'MEDIUM', 'HIGH', 'URGENT') DEFAULT 'MEDIUM',
    assigned_to INT,
    estimated_hours DECIMAL(8,2),
    actual_hours DECIMAL(8,2),
    start_date DATETIME,
    expected_completion DATE,
    actual_completion_date DATE,
    total_cost DECIMAL(10,2),
    supplier_order_count INT DEFAULT 0,
    notes LONGTEXT,
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE RESTRICT,
    FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE SET NULL,
    INDEX idx_workorder_number (workorder_number),
    INDEX idx_status (status),
    INDEX idx_customer_id (customer_id),
    INDEX idx_assigned_to (assigned_to),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- ORDERS (BESTELLINGEN) — UITGEBREID
-- ============================================================================

CREATE TABLE IF NOT EXISTS orders (
    id INT PRIMARY KEY AUTO_INCREMENT,
    order_number VARCHAR(30) NOT NULL UNIQUE COMMENT 'BES-2026-0001',
    supplier_id INT NOT NULL,
    workorder_id INT NULL COMMENT 'Optionele koppeling met werkorder',
    supplier_reference VARCHAR(255) COMMENT 'Referentie bij leverancier',
    subtotal DECIMAL(10,2) DEFAULT 0.00,
    vat_amount DECIMAL(10,2) DEFAULT 0.00,
    total_price DECIMAL(10,2) DEFAULT 0.00,
    currency VARCHAR(3) DEFAULT 'EUR',
    vat_percentage DECIMAL(5,2) DEFAULT 21.00,
    status ENUM('CONCEPT', 'ORDERED', 'CONFIRMED', 'SHIPPED', 'DELIVERED', 'CANCELLED') DEFAULT 'CONCEPT',
    expected_delivery DATE,
    actual_delivery_date DATE,
    ordered_at TIMESTAMP NULL COMMENT 'Moment van bestellen',
    delivered_at TIMESTAMP NULL COMMENT 'Moment van levering',
    tracking_number VARCHAR(255),
    hide_prices BOOLEAN DEFAULT 0 COMMENT 'Prijzen verbergen op bestelbon',
    notes LONGTEXT,
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE RESTRICT,
    FOREIGN KEY (workorder_id) REFERENCES workorders(id) ON DELETE SET NULL,
    INDEX idx_order_number (order_number),
    INDEX idx_status (status),
    INDEX idx_workorder_id (workorder_id),
    INDEX idx_supplier_id (supplier_id),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- ORDER ITEMS (BESTELLIJNEN)
-- ============================================================================

CREATE TABLE IF NOT EXISTS order_items (
    id INT PRIMARY KEY AUTO_INCREMENT,
    order_id INT NOT NULL,
    stock_item_id INT NULL COMMENT 'Koppeling met voorraad',
    part_code VARCHAR(100) NOT NULL,
    part_name VARCHAR(255),
    quantity INT NOT NULL DEFAULT 1,
    unit_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    total_price DECIMAL(10,2) GENERATED ALWAYS AS (quantity * unit_price) STORED,
    received_quantity INT DEFAULT 0 COMMENT 'Ontvangen aantal',
    is_received BOOLEAN DEFAULT 0 COMMENT 'Volledig ontvangen?',
    currency VARCHAR(3) DEFAULT 'EUR',
    supplier_part_code VARCHAR(100),
    notes LONGTEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    FOREIGN KEY (stock_item_id) REFERENCES stock_items(id) ON DELETE SET NULL,
    INDEX idx_order_id (order_id),
    INDEX idx_part_code (part_code),
    INDEX idx_stock_item_id (stock_item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- ORDER STATUS HISTORY (AUDIT TRAIL)
-- ============================================================================

CREATE TABLE IF NOT EXISTS order_status_history (
    id INT PRIMARY KEY AUTO_INCREMENT,
    order_id INT NOT NULL,
    old_status VARCHAR(20),
    new_status VARCHAR(20) NOT NULL,
    changed_by INT,
    notes VARCHAR(500),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    INDEX idx_order_id (order_id),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- STOCK & INVENTORY (VOORRAAD)
-- ============================================================================

CREATE TABLE IF NOT EXISTS stock_items (
    id INT PRIMARY KEY AUTO_INCREMENT,
    part_code VARCHAR(100) NOT NULL UNIQUE,
    part_name VARCHAR(255) NOT NULL,
    category VARCHAR(100),
    quantity INT DEFAULT 0,
    minimum_quantity INT DEFAULT 10,
    reorder_quantity INT DEFAULT 50,
    unit_cost DECIMAL(10,2),
    sell_price DECIMAL(10,2),
    location VARCHAR(100),
    supplier_id INT,
    last_updated TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE SET NULL,
    INDEX idx_part_code (part_code),
    INDEX idx_quantity (quantity),
    INDEX idx_category (category),
    INDEX idx_supplier_id (supplier_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_movements (
    id INT PRIMARY KEY AUTO_INCREMENT,
    stock_id INT NOT NULL,
    quantity INT NOT NULL,
    type ENUM('IN', 'OUT', 'ADJUSTMENT') NOT NULL,
    reference_type VARCHAR(50) COMMENT 'order, werkorder, handmatig',
    reference_id INT,
    notes VARCHAR(255),
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (stock_id) REFERENCES stock_items(id) ON DELETE CASCADE,
    INDEX idx_stock_id (stock_id),
    INDEX idx_type (type),
    INDEX idx_reference (reference_type, reference_id),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- NOTIFICATIONS
-- ============================================================================

CREATE TABLE IF NOT EXISTS notifications_log (
    id INT PRIMARY KEY AUTO_INCREMENT,
    recipient_email VARCHAR(255) NOT NULL,
    recipient_phone VARCHAR(20),
    event_type VARCHAR(50),
    subject VARCHAR(255),
    body LONGTEXT,
    channel ENUM('EMAIL', 'SMS', 'IN_APP') DEFAULT 'EMAIL',
    status ENUM('PENDING', 'SENT', 'DELIVERED', 'FAILED') DEFAULT 'PENDING',
    error_message VARCHAR(512),
    sent_at TIMESTAMP NULL,
    read_at TIMESTAMP NULL,
    reference_type VARCHAR(50),
    reference_id INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_event_type (event_type),
    INDEX idx_status (status),
    INDEX idx_recipient_email (recipient_email),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- INVOICES (FACTUREN) — REFERENTIE
-- ============================================================================

CREATE TABLE IF NOT EXISTS invoices (
    id INT PRIMARY KEY AUTO_INCREMENT,
    invoice_number VARCHAR(30) NOT NULL UNIQUE,
    type ENUM('factuur', 'creditnota') DEFAULT 'factuur',
    customer_id INT NOT NULL,
    workorder_id INT,
    order_id INT COMMENT 'Koppeling met bestelling (inkoopfactuur)',
    subtotal DECIMAL(10,2) DEFAULT 0.00,
    vat_amount DECIMAL(10,2) DEFAULT 0.00,
    total DECIMAL(10,2) DEFAULT 0.00,
    payment_status ENUM('concept', 'open', 'betaald', 'vervallen', 'geannuleerd') DEFAULT 'concept',
    issue_date DATE NOT NULL,
    due_date DATE NOT NULL,
    paid_date DATE,
    notes LONGTEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE RESTRICT,
    FOREIGN KEY (workorder_id) REFERENCES workorders(id) ON DELETE SET NULL,
    INDEX idx_invoice_number (invoice_number),
    INDEX idx_customer_id (customer_id),
    INDEX idx_payment_status (payment_status),
    INDEX idx_due_date (due_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- COMPOSITE INDEXES
-- ============================================================================

CREATE INDEX idx_orders_supplier_status ON orders(supplier_id, status);
CREATE INDEX idx_orders_workorder_status ON orders(workorder_id, status);
CREATE INDEX idx_stock_movements_stock_created ON stock_movements(stock_id, created_at);
CREATE INDEX idx_notifications_created_status ON notifications_log(created_at, status);

-- ============================================================================
-- VIEWS
-- ============================================================================

CREATE OR REPLACE VIEW v_pending_orders AS
SELECT
    o.id,
    o.order_number,
    o.supplier_id,
    s.name AS supplier_name,
    s.supplier_number,
    o.workorder_id,
    w.workorder_number,
    o.status,
    o.total_price,
    o.expected_delivery,
    o.created_at,
    COUNT(oi.id) AS items_count
FROM orders o
JOIN suppliers s ON o.supplier_id = s.id
LEFT JOIN workorders w ON o.workorder_id = w.id
LEFT JOIN order_items oi ON o.id = oi.order_id
WHERE o.status IN ('CONCEPT', 'ORDERED', 'CONFIRMED', 'SHIPPED')
GROUP BY o.id;

CREATE OR REPLACE VIEW v_low_stock_items AS
SELECT
    si.id,
    si.part_code,
    si.part_name,
    si.quantity,
    si.minimum_quantity,
    (si.minimum_quantity - si.quantity) AS quantity_needed,
    si.supplier_id,
    s.name AS supplier_name,
    s.supplier_number
FROM stock_items si
LEFT JOIN suppliers s ON si.supplier_id = s.id
WHERE si.quantity <= si.minimum_quantity AND si.quantity >= 0
ORDER BY si.quantity ASC;

CREATE OR REPLACE VIEW v_order_summary AS
SELECT
    DATE(o.created_at) AS order_date,
    COUNT(DISTINCT o.id) AS order_count,
    COUNT(DISTINCT o.supplier_id) AS supplier_count,
    SUM(o.total_price) AS total_amount,
    COUNT(DISTINCT o.workorder_id) AS workorder_count
FROM orders o
WHERE o.status != 'CANCELLED'
GROUP BY DATE(o.created_at);

CREATE OR REPLACE VIEW v_supplier_overview AS
SELECT
    s.id,
    s.supplier_number,
    s.name,
    s.category,
    s.status,
    s.city,
    s.country,
    s.avg_delivery_days,
    COUNT(DISTINCT o.id) AS total_orders,
    COUNT(DISTINCT CASE WHEN o.status IN ('ORDERED', 'CONFIRMED', 'SHIPPED') THEN o.id END) AS active_orders,
    COALESCE(SUM(CASE WHEN o.status != 'CANCELLED' THEN o.total_price END), 0) AS total_spend,
    MAX(o.created_at) AS last_order_date
FROM suppliers s
LEFT JOIN orders o ON s.id = o.supplier_id
GROUP BY s.id;

-- ============================================================================
-- SAMPLE DATA
-- ============================================================================

SET FOREIGN_KEY_CHECKS=1;
