/**
 * GARAGEPRO Migration V2 — Leveranciers & Bestellingen uitbreiding
 * Voer dit uit op een bestaande V1 database om alle nieuwe kolommen/tabellen toe te voegen.
 */

USE garagepro;

-- ============================================================================
-- SUPPLIERS: nieuwe kolommen toevoegen
-- ============================================================================

ALTER TABLE suppliers
    ADD COLUMN supplier_number VARCHAR(20) NULL UNIQUE AFTER id,
    ADD COLUMN email_invoicing VARCHAR(255) NULL AFTER email,
    ADD COLUMN email_orders VARCHAR(255) NULL AFTER email_invoicing,
    ADD COLUMN phone2 VARCHAR(20) NULL AFTER phone,
    ADD COLUMN mobile VARCHAR(20) NULL AFTER phone2,
    ADD COLUMN language VARCHAR(20) DEFAULT 'Nederlands' AFTER country,
    ADD COLUMN vat_number VARCHAR(50) NULL AFTER language,
    ADD COLUMN vat_percentage DECIMAL(5,2) DEFAULT 21.00 AFTER vat_number,
    ADD COLUMN customer_number VARCHAR(100) NULL AFTER vat_percentage,
    ADD COLUMN iban VARCHAR(34) NULL AFTER customer_number,
    ADD COLUMN category ENUM('onderdelen', 'elektronica', 'banden', 'olie_vloeistoffen', 'carrosserie', 'gereedschap', 'diensten', 'overig') DEFAULT 'onderdelen' AFTER iban,
    ADD COLUMN result_account VARCHAR(100) NULL AFTER category,
    ADD COLUMN hide_prices_on_order BOOLEAN DEFAULT 0 AFTER result_account,
    ADD COLUMN payment_terms INT DEFAULT 30 AFTER avg_delivery_days,
    ADD COLUMN minimum_order_amount DECIMAL(10,2) DEFAULT 0.00 AFTER payment_terms,
    ADD COLUMN status ENUM('actief', 'inactief', 'geblokkeerd') DEFAULT 'actief' AFTER minimum_order_amount;

-- Genereer supplier_number voor bestaande leveranciers
SET @counter = 0;
UPDATE suppliers SET supplier_number = CONCAT('L-', LPAD(@counter := @counter + 1, 4, '0')) WHERE supplier_number IS NULL ORDER BY id;
ALTER TABLE suppliers MODIFY supplier_number VARCHAR(20) NOT NULL;

-- Supplier type → category mapping
UPDATE suppliers SET category = 'onderdelen' WHERE type = 'parts';
UPDATE suppliers SET category = 'elektronica' WHERE type = 'electronics';
UPDATE suppliers SET category = 'diensten' WHERE type = 'services';

-- Indexes
ALTER TABLE suppliers ADD INDEX idx_supplier_number (supplier_number);
ALTER TABLE suppliers ADD INDEX idx_category (category);
ALTER TABLE suppliers ADD INDEX idx_status (status);
ALTER TABLE suppliers ADD INDEX idx_vat_number (vat_number);

-- ============================================================================
-- SUPPLIER CREDENTIALS: portal_url toevoegen
-- ============================================================================

ALTER TABLE supplier_credentials
    ADD COLUMN portal_url VARCHAR(255) NULL AFTER api_endpoint;

-- ============================================================================
-- SUPPLIER CONTACTS (nieuw)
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
-- ORDERS: nieuwe kolommen
-- ============================================================================

ALTER TABLE orders
    ADD COLUMN order_number VARCHAR(30) NULL UNIQUE AFTER id,
    ADD COLUMN subtotal DECIMAL(10,2) DEFAULT 0.00 AFTER supplier_reference,
    ADD COLUMN vat_amount DECIMAL(10,2) DEFAULT 0.00 AFTER subtotal,
    ADD COLUMN vat_percentage DECIMAL(5,2) DEFAULT 21.00 AFTER currency,
    ADD COLUMN ordered_at TIMESTAMP NULL AFTER actual_delivery_date,
    ADD COLUMN delivered_at TIMESTAMP NULL AFTER ordered_at,
    ADD COLUMN hide_prices BOOLEAN DEFAULT 0 AFTER tracking_number;

-- Update status enum
ALTER TABLE orders MODIFY COLUMN status ENUM('CONCEPT', 'ORDERED', 'CONFIRMED', 'SHIPPED', 'DELIVERED', 'CANCELLED') DEFAULT 'CONCEPT';

-- Rename existing PENDING → CONCEPT
UPDATE orders SET status = 'CONCEPT' WHERE status = 'PENDING';

-- Genereer order_number voor bestaande orders
SET @counter = 0;
UPDATE orders SET order_number = CONCAT('BES-', YEAR(created_at), '-', LPAD(@counter := @counter + 1, 4, '0')) WHERE order_number IS NULL ORDER BY id;
ALTER TABLE orders MODIFY order_number VARCHAR(30) NOT NULL;

-- Make workorder_id nullable
ALTER TABLE orders MODIFY workorder_id INT NULL;

ALTER TABLE orders ADD INDEX idx_order_number (order_number);

-- ============================================================================
-- ORDER ITEMS: ontvangst kolommen
-- ============================================================================

ALTER TABLE order_items
    ADD COLUMN stock_item_id INT NULL AFTER order_id,
    ADD COLUMN received_quantity INT DEFAULT 0 AFTER total_price,
    ADD COLUMN is_received BOOLEAN DEFAULT 0 AFTER received_quantity;

ALTER TABLE order_items ADD INDEX idx_stock_item_id (stock_item_id);

-- ============================================================================
-- ORDER STATUS HISTORY (nieuw — audit trail)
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
-- WORKORDERS: workorder_number + INVOICED status
-- ============================================================================

ALTER TABLE workorders
    ADD COLUMN workorder_number VARCHAR(30) NULL UNIQUE AFTER id;

ALTER TABLE workorders MODIFY COLUMN status ENUM('OPEN', 'IN_PROGRESS', 'WAITING_PARTS', 'WAITING_APPROVAL', 'COMPLETED', 'INVOICED', 'CANCELLED') DEFAULT 'OPEN';

-- Genereer workorder_number voor bestaande werkorders
SET @counter = 0;
UPDATE workorders SET workorder_number = CONCAT('WO-', YEAR(created_at), '-', LPAD(@counter := @counter + 1, 4, '0')) WHERE workorder_number IS NULL ORDER BY id;

-- ============================================================================
-- STOCK_ITEMS: sell_price
-- ============================================================================

ALTER TABLE stock_items ADD COLUMN sell_price DECIMAL(10,2) NULL AFTER unit_cost;

-- ============================================================================
-- VIEWS bijwerken
-- ============================================================================

CREATE OR REPLACE VIEW v_pending_orders AS
SELECT
    o.id, o.order_number, o.supplier_id, s.name AS supplier_name, s.supplier_number,
    o.workorder_id, w.workorder_number, o.status, o.total_price, o.expected_delivery,
    o.created_at, COUNT(oi.id) AS items_count
FROM orders o
JOIN suppliers s ON o.supplier_id = s.id
LEFT JOIN workorders w ON o.workorder_id = w.id
LEFT JOIN order_items oi ON o.id = oi.order_id
WHERE o.status IN ('CONCEPT', 'ORDERED', 'CONFIRMED', 'SHIPPED')
GROUP BY o.id;

CREATE OR REPLACE VIEW v_supplier_overview AS
SELECT
    s.id, s.supplier_number, s.name, s.category, s.status, s.city, s.country,
    s.avg_delivery_days, COUNT(DISTINCT o.id) AS total_orders,
    COUNT(DISTINCT CASE WHEN o.status IN ('ORDERED', 'CONFIRMED', 'SHIPPED') THEN o.id END) AS active_orders,
    COALESCE(SUM(CASE WHEN o.status != 'CANCELLED' THEN o.total_price END), 0) AS total_spend,
    MAX(o.created_at) AS last_order_date
FROM suppliers s
LEFT JOIN orders o ON s.id = o.supplier_id
GROUP BY s.id;

SELECT 'Migration V2 voltooid!' AS result;
