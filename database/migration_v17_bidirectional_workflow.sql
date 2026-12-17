/**
 * Migration V17 - Bidirectionele Workflow & Workorder Revisions
 * 
 * Doel: Monteur kan tijdens reparatie extra schade ontdekken en status terug
 *       zetten naar WAITING_APPROVAL voor klant goedkeuring.
 */

USE garagepro;

-- Workorder Revisions Table
CREATE TABLE IF NOT EXISTS workorder_revisions (
    id INT PRIMARY KEY AUTO_INCREMENT,
    workorder_id INT NOT NULL,
    revision_number INT NOT NULL DEFAULT 1,
    
    reason ENUM(
        'extra_damage_found',
        'parts_unavailable',
        'additional_work_needed',
        'customer_request',
        'estimate_adjustment'
    ) NOT NULL DEFAULT 'extra_damage_found',
    
    description LONGTEXT NOT NULL,
    internal_notes LONGTEXT,
    
    additional_cost_estimate DECIMAL(10,2) DEFAULT 0.00,
    additional_hours_estimate DECIMAL(8,2) DEFAULT 0.00,
    
    status ENUM('pending', 'approved', 'rejected', 'auto_approved') DEFAULT 'pending',
    
    approval_date DATETIME NULL,
    approved_by_customer_id INT NULL,
    rejection_reason LONGTEXT NULL,
    
    from_status VARCHAR(50),
    to_status VARCHAR(50) DEFAULT 'WAITING_APPROVAL',
    
    created_by INT NOT NULL,
    created_by_name VARCHAR(100),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    INDEX idx_workorder (workorder_id),
    INDEX idx_status (status),
    
    CONSTRAINT fk_revision_workorder 
        FOREIGN KEY (workorder_id) 
        REFERENCES workorders(id) 
        ON DELETE CASCADE
        
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Status History Table
CREATE TABLE IF NOT EXISTS workorder_status_history (
    id INT PRIMARY KEY AUTO_INCREMENT,
    workorder_id INT NOT NULL,
    
    from_status VARCHAR(50),
    to_status VARCHAR(50) NOT NULL,
    
    transition_type ENUM('forward', 'backward', 'skip', 'reset') DEFAULT 'forward',
    
    reason LONGTEXT,
    revision_id INT NULL,
    
    changed_by INT NOT NULL,
    changed_by_name VARCHAR(100),
    changed_by_role VARCHAR(50),
    
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    INDEX idx_workorder (workorder_id),
    INDEX idx_created_at (created_at),
    
    CONSTRAINT fk_status_history_workorder 
        FOREIGN KEY (workorder_id) 
        REFERENCES workorders(id) 
        ON DELETE CASCADE,
        
    CONSTRAINT fk_status_history_revision 
        FOREIGN KEY (revision_id) 
        REFERENCES workorder_revisions(id) 
        ON DELETE SET NULL
        
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Customer Approvals Table
CREATE TABLE IF NOT EXISTS customer_approvals (
    id INT PRIMARY KEY AUTO_INCREMENT,
    workorder_id INT NOT NULL,
    revision_id INT NULL,
    
    approval_type ENUM('quote', 'extra_work', 'cost_increase', 'timeline_extension') NOT NULL,
    
    description LONGTEXT NOT NULL,
    estimated_cost DECIMAL(10,2) DEFAULT 0.00,
    
    status ENUM('pending', 'approved', 'rejected', 'expired') DEFAULT 'pending',
    
    approved_at DATETIME NULL,
    rejected_at DATETIME NULL,
    approved_by_name VARCHAR(100),
    approved_by_email VARCHAR(255),
    approval_method ENUM('email', 'phone', 'portal', 'in_person') NULL,
    rejection_reason LONGTEXT NULL,
    
    expires_at DATETIME NULL,
    reminder_sent_at DATETIME NULL,
    
    created_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    INDEX idx_workorder (workorder_id),
    INDEX idx_status (status),
    
    CONSTRAINT fk_approval_workorder 
        FOREIGN KEY (workorder_id) 
        REFERENCES workorders(id) 
        ON DELETE CASCADE,
        
    CONSTRAINT fk_approval_revision 
        FOREIGN KEY (revision_id) 
        REFERENCES workorder_revisions(id) 
        ON DELETE CASCADE
        
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Add columns to workorders
ALTER TABLE workorders 
    ADD COLUMN IF NOT EXISTS revision_count INT DEFAULT 0 AFTER supplier_order_count,
    ADD COLUMN IF NOT EXISTS current_revision_id INT NULL AFTER revision_count,
    ADD COLUMN IF NOT EXISTS pending_approval BOOLEAN DEFAULT FALSE AFTER current_revision_id;

-- Create view for pending approvals
CREATE OR REPLACE VIEW v_pending_approvals AS
SELECT 
    w.id as workorder_id,
    w.workorder_number,
    w.customer_name,
    w.status as workorder_status,
    ca.id as approval_id,
    ca.approval_type,
    ca.estimated_cost,
    ca.status as approval_status,
    ca.created_at
FROM workorders w
JOIN customer_approvals ca ON w.id = ca.workorder_id
WHERE ca.status = 'pending';

SELECT 'Migration V17 voltooid!' as status;
