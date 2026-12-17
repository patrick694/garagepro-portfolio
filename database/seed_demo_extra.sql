-- GaragePro demo dataset, part 2 (fictional)
-- Employees, suppliers and stock so Personeel, Werkbrug,
-- Tijdregistratie, Voorraad, Leveranciers and Bestellingen show data.

INSERT IGNORE INTO employees (id, name, first_name, email, phone, function_title, role, hourly_rate, start_date) VALUES
(101, 'Demo', 'Monteur', 'monteur@garagepro.local', '+32 470 00 01 01', 'Hoofdmonteur', 'monteur', 65.00, CURDATE() - INTERVAL 400 DAY),
(102, 'Voorbeeld', 'Lisa', 'lisa.voorbeeld@garagepro.local', '+32 470 00 01 02', 'Monteur', 'monteur', 58.00, CURDATE() - INTERVAL 220 DAY),
(103, 'Test', 'Receptie', 'receptie@garagepro.local', '+32 470 00 01 03', 'Receptie / planning', 'receptie', 45.00, CURDATE() - INTERVAL 150 DAY);

INSERT IGNORE INTO suppliers (id, supplier_number, name, contact_person, email, phone, city, postal_code, category, avg_delivery_days, payment_terms, status) VALUES
(101, 'LEV-101', 'AutoParts Demo', 'Jan Voorbeeld', 'orders@autoparts-demo.example.be', '+32 9 000 01 01', 'Gent', '9000', 'onderdelen', 1, 30, 'actief'),
(102, 'LEV-102', 'Banden Voorbeeld BV', 'Piet Test', 'info@banden-voorbeeld.example.be', '+32 9 000 01 02', 'Aalst', '9300', 'banden', 2, 30, 'actief'),
(103, 'LEV-103', 'Olie & Vloeistoffen Demo', 'Sofie Demo', 'sales@olie-demo.example.be', '+32 9 000 01 03', 'Wetteren', '9230', 'olie_vloeistoffen', 3, 14, 'actief');

INSERT IGNORE INTO stock_items (id, part_code, part_number, part_name, category, quantity, quantity_in_stock, minimum_quantity, minimum_stock, unit_cost, purchase_price, sell_price, location, supplier_id) VALUES
(101, 'OLIE-5W30-1L', '5W30-1L', 'Motorolie 5W30 1L', 'olie_vloeistoffen', 48, 48, 12, 12, 6.50, 6.50, 12.95, 'A1', 103),
(102, 'FILTER-OLIE-01', 'OF-101', 'Oliefilter universeel', 'onderdelen', 25, 25, 10, 10, 4.20, 4.20, 9.95, 'A2', 101),
(103, 'REM-BLOK-VW', 'RB-VW-2019', 'Remblokken voor VW Golf', 'onderdelen', 8, 8, 6, 6, 28.00, 28.00, 59.95, 'B1', 101),
(104, 'BAND-205-55-16', '205/55R16', 'Band 205/55 R16 zomer', 'banden', 16, 16, 8, 8, 52.00, 52.00, 89.95, 'C1', 102),
(105, 'ACCU-70AH', '70AH-720A', 'Accu 70Ah 720A', 'elektronica', 5, 5, 4, 4, 68.00, 68.00, 129.95, 'B2', 101),
(106, 'RUITENWISSER-SET', 'RW-650', 'Ruitenwissers set 650mm', 'onderdelen', 30, 30, 10, 10, 9.00, 9.00, 24.95, 'A3', 101),
(107, 'KOELVLOEISTOF-5L', 'KV-G12-5L', 'Koelvloeistof G12 5L', 'olie_vloeistoffen', 3, 3, 6, 6, 11.00, 11.00, 22.95, 'A1', 103),
(108, 'BOUGIE-IRIDIUM', 'NGK-IR-4', 'Bougie iridium', 'elektronica', 40, 40, 16, 16, 7.50, 7.50, 16.95, 'B3', 101);
