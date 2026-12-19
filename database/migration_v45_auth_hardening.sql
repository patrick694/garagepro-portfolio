-- v45: auth-hardening (hardcore ronde).
-- 1) token_version op users + customer_portal_accounts: access-JWTs
--    dragen 'tv'; wachtwoord-/2FA-wijziging verhoogt de versie zodat
--    bestaande JWTs direct dood zijn i.p.v. tot expiry te overleven.
-- 2) google_oauth_states: server-side, eenmalige OAuth-state gebonden
--    aan user + browser-cookie (binder-hash), i.p.v. alleen een
--    HMAC-state die herbruikbaar was en toekomstige timestamps slikte.
-- 3) Legacy plaintext portaal-tokens (invite/reset) ongeldig maken:
--    alleen SHA-256-hashes (64 hex) blijven bestaan; de hash-als-token
--    fallback in de code is verwijderd.
-- Idempotent (IF NOT EXISTS) zodat docker_init + migratie samenvallen.

ALTER TABLE users
  ADD COLUMN IF NOT EXISTS token_version INT NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS password_changed_at DATETIME NULL;

ALTER TABLE customer_portal_accounts
  ADD COLUMN IF NOT EXISTS token_version INT NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS password_changed_at DATETIME NULL;

CREATE TABLE IF NOT EXISTS google_oauth_states (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nonce_hash CHAR(64) NOT NULL,
  binder_hash CHAR(64) NOT NULL,
  user_id INT NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_google_oauth_nonce (nonce_hash),
  KEY idx_google_oauth_user (user_id, used_at),
  CONSTRAINT fk_google_oauth_user FOREIGN KEY (user_id)
    REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

UPDATE customer_portal_accounts
   SET invite_token = NULL, invite_expires = NULL
 WHERE invite_token IS NOT NULL
   AND invite_token NOT REGEXP '^[0-9a-f]{64}$';

UPDATE customer_portal_accounts
   SET reset_token = NULL, reset_expires = NULL
 WHERE reset_token IS NOT NULL
   AND reset_token NOT REGEXP '^[0-9a-f]{64}$';
