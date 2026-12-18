/**
 * GARAGEPRO Database Schema
 * MariaDB 10.x
 * Charset: utf8mb4
 * Collation: utf8mb4_unicode_ci
 */

-- Create database
CREATE DATABASE IF NOT EXISTS garagepro CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE garagepro;

-- ============================================================================
-- SUPPLIERS TABLE & RELATED
-- ============================================================================

-- Users table (required for created_by, assigned_to references)
CREATE TABLE IF NOT EXISTS users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    email VARCHAR(255) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    name VARCHAR(255) NOT NULL,
    role ENUM('admin', 'monteur', 'receptie', 'boekhouder') DEFAULT 'monteur',
    is_active BOOLEAN DEFAULT 1,
    last_login TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    INDEX idx_email (email),
    INDEX idx_role (role),
    INDEX idx_is_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Vehicles table (required for workorders.vehicle_id)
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
    
    INDEX idx_license_plate (license_plate),
    INDEX idx_customer_id (customer_id),
    INDEX idx_vin (vin)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS suppliers (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(255) NOT NULL UNIQUE,
    email VARCHAR(255) NOT NULL,
    phone VARCHAR(20),
    website VARCHAR(255),
    type ENUM('parts', 'electronics', 'services') NOT NULL,
    contact_person VARCHAR(255),
    address VARCHAR(255),
    city VARCHAR(100),
    postal_code VARCHAR(20),
    country VARCHAR(100),
    avg_delivery_days DECIMAL(5,2),
    is_active BOOLEAN DEFAULT 1,
    notes LONGTEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    INDEX idx_type (type),
    INDEX idx_is_active (is_active),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS supplier_credentials (
    id INT PRIMARY KEY AUTO_INCREMENT,
    supplier_id INT NOT NULL UNIQUE,
    api_key VARCHAR(512),
    api_endpoint VARCHAR(255),
    username VARCHAR(255),
    password VARCHAR(512),
    auth_token VARCHAR(1024),
    token_expires_at TIMESTAMP NULL,
    is_active BOOLEAN DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE CASCADE,
    INDEX idx_is_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- ORDERS TABLE & RELATED
-- ============================================================================

CREATE TABLE IF NOT EXISTS orders (
    id INT PRIMARY KEY AUTO_INCREMENT,
    supplier_id INT NOT NULL,
    workorder_id INT NOT NULL,
    supplier_reference VARCHAR(255),
    total_price DECIMAL(10,2),
    currency VARCHAR(3) DEFAULT 'EUR',
    status ENUM('PENDING', 'ORDERED', 'CONFIRMED', 'SHIPPED', 'DELIVERED', 'CANCELLED') DEFAULT 'PENDING',
    expected_delivery DATE,
    actual_delivery_date DATE,
    tracking_number VARCHAR(255),
    notes LONGTEXT,
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE RESTRICT,
    INDEX idx_status (status),
    INDEX idx_workorder_id (workorder_id),
    INDEX idx_supplier_id (supplier_id),
    INDEX idx_created_at (created_at),
    UNIQUE KEY uk_supplier_reference (supplier_reference)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_items (
    id INT PRIMARY KEY AUTO_INCREMENT,
    order_id INT NOT NULL,
    part_code VARCHAR(100) NOT NULL,
    part_name VARCHAR(255),
    quantity INT NOT NULL,
    unit_price DECIMAL(10,2) NOT NULL,
    total_price DECIMAL(10,2),
    currency VARCHAR(3) DEFAULT 'EUR',
    supplier_part_code VARCHAR(100),
    notes LONGTEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    INDEX idx_order_id (order_id),
    INDEX idx_part_code (part_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- WORKORDERS TABLE (EXTENDED)
-- ============================================================================

CREATE TABLE IF NOT EXISTS workorders (
    id INT PRIMARY KEY AUTO_INCREMENT,
    customer_id INT NOT NULL,
    vehicle_id INT,
    description LONGTEXT,
    status ENUM('OPEN', 'IN_PROGRESS', 'WAITING_PARTS', 'WAITING_APPROVAL', 'COMPLETED', 'CANCELLED') DEFAULT 'OPEN',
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
    
    INDEX idx_status (status),
    INDEX idx_customer_id (customer_id),
    INDEX idx_assigned_to (assigned_to),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- CUSTOMERS TABLE (REFERENCE)
-- ============================================================================

CREATE TABLE IF NOT EXISTS customers (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(255) NOT NULL,
    email VARCHAR(255),
    phone VARCHAR(20),
    address VARCHAR(255),
    city VARCHAR(100),
    postal_code VARCHAR(20),
    country VARCHAR(100),
    is_active BOOLEAN DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    INDEX idx_name (name),
    INDEX idx_email (email),
    INDEX idx_is_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- STOCK & INVENTORY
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
    location VARCHAR(100),
    supplier_id INT,
    last_updated TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE SET NULL,
    INDEX idx_part_code (part_code),
    INDEX idx_quantity (quantity),
    INDEX idx_category (category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_movements (
    id INT PRIMARY KEY AUTO_INCREMENT,
    stock_id INT NOT NULL,
    quantity INT NOT NULL,
    type ENUM('IN', 'OUT', 'ADJUSTMENT') NOT NULL,
    reference_type VARCHAR(50),
    reference_id INT,
    notes VARCHAR(255),
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (stock_id) REFERENCES stock_items(id) ON DELETE CASCADE,
    INDEX idx_stock_id (stock_id),
    INDEX idx_type (type),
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
-- SAMPLE DATA
-- ============================================================================

-- Insert sample suppliers
INSERT INTO suppliers (name, email, type, contact_person, city, country, avg_delivery_days, is_active)
VALUES
    ('ACE Auto Parts', 'contact@aceparts.com', 'parts', 'John Smith', 'Amsterdam', 'Netherlands', 3.5, 1),
    ('ElectroSupply Europe', 'sales@electrosupply.eu', 'electronics', 'Maria Garcia', 'Barcelona', 'Spain', 5.0, 1),
    ('Mock Supplier', 'test@mock.local', 'parts', 'Test User', 'Test City', 'Netherlands', 2.0, 1);

-- Insert sample stock items
INSERT INTO stock_items (part_code, part_name, category, quantity, minimum_quantity, unit_cost, location, supplier_id)
VALUES
    ('OIL-001', 'Engine Oil 5L', 'Fluids', 15, 10, 25.00, 'A1', 1),
    ('BATT-001', 'Car Battery 12V', 'Electrical', 5, 3, 120.00, 'B2', 1),
    ('FILT-001', 'Air Filter', 'Filters', 20, 10, 12.50, 'A2', 1),
    ('BULB-001', 'LED Headlight', 'Lights', 8, 5, 35.00, 'C1', 2);

-- Insert sample customers
INSERT INTO customers (name, email, phone, city, country, is_active)
VALUES
    ('John Doe', 'john@example.com', '+31612345678', 'Amsterdam', 'Netherlands', 1),
    ('Jane Smith', 'jane@example.com', '+31687654321', 'Rotterdam', 'Netherlands', 1),
    ('Bob Johnson', 'bob@example.com', '+31698765432', 'Utrecht', 'Netherlands', 1);

-- ============================================================================
-- INDEXES FOR PERFORMANCE
-- ============================================================================

-- Create composite indexes for common queries
CREATE INDEX idx_orders_supplier_status ON orders(supplier_id, status);
CREATE INDEX idx_orders_workorder_status ON orders(workorder_id, status);
CREATE INDEX idx_stock_movements_stock_created ON stock_movements(stock_id, created_at);
CREATE INDEX idx_notifications_created_status ON notifications_log(created_at, status);

-- ============================================================================
-- VIEWS (OPTIONAL)
-- ============================================================================

CREATE VIEW v_pending_orders AS
SELECT 
    o.id,
    o.supplier_id,
    s.name as supplier_name,
    o.workorder_id,
    o.status,
    o.created_at,
    COUNT(oi.id) as items_count
FROM orders o
JOIN suppliers s ON o.supplier_id = s.id
LEFT JOIN order_items oi ON o.id = oi.order_id
WHERE o.status = 'PENDING'
GROUP BY o.id, o.supplier_id, s.name, o.workorder_id, o.status, o.created_at;

CREATE VIEW v_low_stock_items AS
SELECT 
    id,
    part_code,
    part_name,
    quantity,
    minimum_quantity,
    (minimum_quantity - quantity) as quantity_needed
FROM stock_items
WHERE quantity <= minimum_quantity AND quantity > 0
ORDER BY quantity ASC;

CREATE VIEW v_order_summary AS
SELECT 
    DATE(o.created_at) as order_date,
    COUNT(DISTINCT o.id) as order_count,
    COUNT(DISTINCT o.supplier_id) as supplier_count,
    SUM(o.total_price) as total_amount,
    COUNT(DISTINCT o.workorder_id) as workorder_count
FROM orders o
WHERE o.status != 'CANCELLED'
GROUP BY DATE(o.created_at);
