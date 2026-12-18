-- Vehicle inspection date shown in UI
ALTER TABLE vehicles ADD COLUMN IF NOT EXISTS keurings_datum DATE NULL;
ALTER TABLE vehicles ADD COLUMN IF NOT EXISTS eerste_inschrijving DATE NULL;
ALTER TABLE vehicles ADD COLUMN IF NOT EXISTS verzekering VARCHAR(100) NULL;
ALTER TABLE vehicles ADD COLUMN IF NOT EXISTS carpass_id VARCHAR(50) NULL;
