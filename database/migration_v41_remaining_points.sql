-- v41: resterende punten — 2FA TOTP, Peppol SMP-cache, anonieme
-- betaallinks, online boeken, security audit-log.
-- Idempotent (IF NOT EXISTS) zodat docker_init + migratie samenvallen.

-- 2FA: secret versleuteld at rest (sodium, Crypto::encrypt).
-- pending_secret = setup gestart maar nog niet bevestigd met code.
CREATE TABLE IF NOT EXISTS user_two_factor (
  user_id INT NOT NULL PRIMARY KEY,
  secret_encrypted TEXT NULL,
  pending_secret_encrypted TEXT NULL,
  enabled_at DATETIME NULL,
  last_used_counter BIGINT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_two_factor_user FOREIGN KEY (user_id)
    REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Recovery codes: alleen SHA-256 hashes, éénmalig bruikbaar.
CREATE TABLE IF NOT EXISTS two_factor_recovery_codes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  code_hash CHAR(64) NOT NULL,
  used_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_2fa_recovery_user (user_id, used_at),
  CONSTRAINT fk_2fa_recovery_user FOREIGN KEY (user_id)
    REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Login-challenges na wachtwoordcontrole (hash-only, kortlevend).
CREATE TABLE IF NOT EXISTS two_factor_challenges (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  attempts INT NOT NULL DEFAULT 0,
  used_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_2fa_challenge_hash (token_hash),
  KEY idx_2fa_challenge_user (user_id, used_at),
  CONSTRAINT fk_2fa_challenge_user FOREIGN KEY (user_id)
    REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Security audit-log (2FA enable/disable/admin-reset e.d.).
CREATE TABLE IF NOT EXISTS security_audit_log (
  id INT AUTO_INCREMENT PRIMARY KEY,
  actor_user_id INT NULL,
  target_user_id INT NULL,
  action VARCHAR(60) NOT NULL,
  details_json LONGTEXT NULL,
  ip_address VARCHAR(45) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_security_audit_action (action, created_at),
  KEY idx_security_audit_target (target_user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Peppol SMP-lookup cache (participant "0208:<nummer>").
CREATE TABLE IF NOT EXISTS peppol_smp_cache (
  participant_id VARCHAR(30) NOT NULL PRIMARY KEY,
  registered TINYINT(1) NOT NULL,
  smp_url VARCHAR(500) NULL,
  checked_at DATETIME NOT NULL,
  expires_at DATETIME NOT NULL,
  KEY idx_smp_cache_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Anonieme betaallinks per factuur (hash-only token, expiry, revoke).
CREATE TABLE IF NOT EXISTS invoice_payment_links (
  id INT AUTO_INCREMENT PRIMARY KEY,
  invoice_id INT NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  revoked_at DATETIME NULL,
  created_by INT NULL,
  last_accessed_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_payment_link_hash (token_hash),
  KEY idx_payment_link_invoice (invoice_id, revoked_at),
  CONSTRAINT fk_payment_link_invoice FOREIGN KEY (invoice_id)
    REFERENCES invoices (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Online boekingen (publiek formulier, status pending tot bevestiging).
CREATE TABLE IF NOT EXISTS online_bookings (
  id INT AUTO_INCREMENT PRIMARY KEY,
  booking_date DATE NOT NULL,
  start_time VARCHAR(5) NOT NULL,
  end_time VARCHAR(5) NOT NULL,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(255) NOT NULL,
  phone VARCHAR(30) NOT NULL,
  license_plate VARCHAR(15) NOT NULL,
  service VARCHAR(120) NOT NULL,
  notes TEXT NULL,
  status ENUM('pending','confirmed','rejected','cancelled') NOT NULL DEFAULT 'pending',
  ip_address VARCHAR(45) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_booking_date_slot (booking_date, start_time, status),
  KEY idx_booking_status (status, booking_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Online-boeken instellingen op company_settings.
ALTER TABLE company_settings
  ADD COLUMN IF NOT EXISTS booking_enabled TINYINT(1) NOT NULL DEFAULT 1,
  ADD COLUMN IF NOT EXISTS booking_open_time VARCHAR(5) NOT NULL DEFAULT '08:00',
  ADD COLUMN IF NOT EXISTS booking_close_time VARCHAR(5) NOT NULL DEFAULT '17:00',
  ADD COLUMN IF NOT EXISTS booking_slot_minutes INT NOT NULL DEFAULT 60,
  ADD COLUMN IF NOT EXISTS booking_capacity_per_slot INT NOT NULL DEFAULT 2;
