-- v40: digitale inspectie per werkbon (checklist + notitie + foto's).
-- Foto's staan als bestand in uploads/inspections/; photos_json bewaart
-- alleen de (onvoorspelbare) bestandsnamen. Idempotent zodat
-- docker_init + migratie samenvallen.
CREATE TABLE IF NOT EXISTS workorder_inspections (
  id INT AUTO_INCREMENT PRIMARY KEY,
  workorder_id INT NOT NULL,
  items_json LONGTEXT NOT NULL,
  notes TEXT NULL,
  photos_json LONGTEXT NULL,
  approval_status VARCHAR(20) NOT NULL DEFAULT 'pending',
  created_by INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_inspections_workorder (workorder_id),
  KEY idx_inspections_approval (approval_status),
  CONSTRAINT fk_inspections_workorder FOREIGN KEY (workorder_id)
    REFERENCES workorders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
