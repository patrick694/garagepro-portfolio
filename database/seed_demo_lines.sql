-- GaragePro demo dataset, part 3 (fictional)
-- Workorder lines, invoice lines and time entries so dashboard
-- margin, worked hours and workorder detail show real data.

INSERT IGNORE INTO workorder_lines (id, workorder_id, type, description, quantity, unit_price, vat_percentage) VALUES
(101, 101, 'arbeid',    'Jaarlijks onderhoud (arbeid)',        1.50, 65.00, 21.0),
(102, 101, 'onderdeel', 'Motorolie 5W30 1L',                   4.00, 12.95, 21.0),
(103, 101, 'onderdeel', 'Oliefilter universeel',                1.00,  9.95, 21.0),
(104, 102, 'arbeid',    'Remblokken vervangen (arbeid)',       1.00, 65.00, 21.0),
(105, 102, 'onderdeel', 'Remblokken voor VW Golf',             1.00, 59.95, 21.0),
(106, 105, 'arbeid',    'Bandenwissel + uitlijning (arbeid)',  1.00, 65.00, 21.0),
(107, 105, 'onderdeel', 'Band 205/55 R16 zomer',               2.00, 89.95, 21.0),
(108, 106, 'arbeid',    'Hybride batterijdiagnose',            2.00, 65.00, 21.0),
(109, 106, 'arbeid',    'Software-update hybride systeem',     0.50, 65.00, 21.0);

INSERT IGNORE INTO invoice_lines (id, invoice_id, description, quantity, unit_price, vat_percentage) VALUES
(101, 101, 'Hybride batterijdiagnose',          2.00, 65.00, 21.0),
(102, 101, 'Software-update hybride systeem',   0.50, 65.00, 21.0),
(103, 102, 'Bandenwissel + uitlijning (arbeid)',1.00, 65.00, 21.0),
(104, 102, 'Uitlijning 3D',                     1.00, 41.61, 21.0),
(105, 103, 'Groot onderhoud + remmen',          1.00, 495.87, 21.0);

INSERT IGNORE INTO time_entries (id, employee_id, employee_name, workorder_id, workorder_number, date, start_time, end_time, break_minutes, total_hours, description, status) VALUES
(101, 101, 'Demo Monteur',  106, 'WO-2026-0106', CURDATE() - INTERVAL 8 DAY, '09:00', '11:30', 0, 2.50, 'Batterijdiagnose en software-update', 'afgerond'),
(102, 102, 'Lisa Voorbeeld',105, 'WO-2026-0105', CURDATE() - INTERVAL 1 DAY, '13:00', '14:00', 0, 1.00, 'Bandenwissel en uitlijning', 'afgerond'),
(103, 101, 'Demo Monteur',  101, 'WO-2026-0101', CURDATE(), '08:30', '10:00', 0, 1.50, 'Jaarlijks onderhoud', 'afgerond');

INSERT IGNORE INTO orders (id, order_number, supplier_id, workorder_id, subtotal, vat_amount, total_price, status, ordered_at, delivered_at) VALUES
(101, 'BEST-2026-0101', 102, 105, 104.00, 21.84, 125.84, 'DELIVERED', NOW() - INTERVAL 3 DAY, NOW() - INTERVAL 1 DAY),
(102, 'BEST-2026-0102', 101, 102, 28.00, 5.88, 33.88, 'ORDERED', NOW() - INTERVAL 1 DAY, NULL);

INSERT IGNORE INTO order_items (id, order_id, stock_item_id, part_code, part_name, quantity, unit_price, received_quantity, is_received) VALUES
(101, 101, 104, 'BAND-205-55-16', 'Band 205/55 R16 zomer', 2, 52.00, 2, 1),
(102, 102, 103, 'REM-BLOK-VW', 'Remblokken voor VW Golf', 1, 28.00, 0, 0);
