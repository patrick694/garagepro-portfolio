-- Demo seed voor de publieke portfolio-repo. Alleen voor lokale demo.
-- Login: admin@garagepro.local / demo1234
INSERT INTO users (email, password_hash, name, role, is_active) VALUES ('admin@garagepro.local', '$2y$10$F1OPZPLZQ250yZb9WuJ0i.bYWhcEAvZlezJ.XDAs31MB5P3TeGwDa', 'Demo Admin', 'admin', 1) ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), role = 'admin', is_active = 1;
