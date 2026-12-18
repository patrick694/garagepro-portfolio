-- GaragePro demo dataset (fictional)
-- Customers, vehicles, work orders and invoices so the local demo
-- shows a living workshop instead of empty screens.

INSERT IGNORE INTO customers (id, type, name, first_name, company_name, email, phone, address, city, postal_code, vat_number, gdpr_consent, last_visit) VALUES
(101, 'particulier', 'Peeters', 'Jan', NULL, 'jan.peeters@example.be', '+32 470 00 00 01', 'Kerkstraat 12', 'Gent', '9000', NULL, 1, CURDATE() - INTERVAL 6 DAY),
(102, 'particulier', 'Janssens', 'Marie', NULL, 'marie.janssens@example.be', '+32 470 00 00 02', 'Stationslaan 3', 'Aalst', '9300', NULL, 1, CURDATE() - INTERVAL 2 DAY),
(103, 'zakelijk', 'Transport Demo BV', NULL, 'Transport Demo BV', 'fleet@transport-demo.example.be', '+32 9 000 00 03', 'Industriepark 8', 'Wetteren', '9230', 'BE 0000.000.103', 1, CURDATE() - INTERVAL 1 DAY),
(104, 'particulier', 'De Smet', 'Koen', NULL, 'koen.desmet@example.be', '+32 470 00 00 04', 'Molenweg 45', 'Lokeren', '9160', NULL, 1, CURDATE() - INTERVAL 14 DAY),
(105, 'zakelijk', 'Bakkerij Voorbeeld', NULL, 'Bakkerij Voorbeeld BV', 'info@bakkerij-voorbeeld.example.be', '+32 9 000 00 05', 'Markt 1', 'Dendermonde', '9200', 'BE 0000.000.105', 1, CURDATE() - INTERVAL 20 DAY),
(106, 'particulier', 'Van Damme', 'Els', NULL, 'els.vandamme@example.be', '+32 470 00 00 06', 'Beukenlaan 7', 'Sint-Niklaas', '9100', NULL, 1, CURDATE() - INTERVAL 30 DAY);

INSERT IGNORE INTO vehicles (id, customer_id, license_plate, vin, make, model, year, fuel_type, mileage, color) VALUES
(101, 101, '1-ABC-101', 'WVWZZZ1KZAW000101', 'Volkswagen', 'Golf', 2019, 'benzine', 98400, 'Grijs'),
(102, 102, '1-ABC-102', 'VF1RFB00G00000102', 'Renault', 'Clio', 2021, 'benzine', 45200, 'Rood'),
(103, 103, '1-ABC-103', 'WDB90663310000103', 'Mercedes-Benz', 'Sprinter', 2020, 'diesel', 156700, 'Wit'),
(104, 104, '1-ABC-104', 'TMBAJ7NE500000104', 'Skoda', 'Octavia', 2018, 'diesel', 132900, 'Blauw'),
(105, 105, '1-ABC-105', 'VF3YBBMFB00000105', 'Peugeot', 'Partner', 2022, 'elektrisch', 38100, 'Wit'),
(106, 106, '1-ABC-106', 'JTDKB20U000000106', 'Toyota', 'Yaris', 2020, 'hybride', 67300, 'Zilver'),
(107, 103, '1-ABC-107', 'WDB90663310000107', 'Mercedes-Benz', 'Vito', 2019, 'diesel', 189300, 'Zwart');

INSERT IGNORE INTO workorders (id, workorder_number, customer_id, customer_name, vehicle_id, vehicle_info, description, status, priority, monteur_name, estimated_hours, planned_date, estimated_cost, created_at) VALUES
(101, 'WO-2026-0101', 101, 'Jan Peeters', 101, 'Volkswagen Golf 1-ABC-101', 'Jaarlijks onderhoud: olie, filters en remcontrole', 'IN_PROGRESS', 'MEDIUM', 'Demo Monteur', 2.50, CURDATE(), 289.00, NOW() - INTERVAL 1 DAY),
(102, 'WO-2026-0102', 102, 'Marie Janssens', 102, 'Renault Clio 1-ABC-102', 'Remblokken vooraan vervangen, piepend geluid bij remmen', 'WAITING_PARTS', 'HIGH', 'Demo Monteur', 1.50, CURDATE() + INTERVAL 1 DAY, 215.00, NOW() - INTERVAL 2 DAY),
(103, 'WO-2026-0103', 103, 'Transport Demo BV', 103, 'Mercedes Sprinter 1-ABC-103', 'Keuring voorbereiden + distributieriem controleren', 'OPEN', 'MEDIUM', NULL, 3.00, CURDATE() + INTERVAL 3 DAY, 450.00, NOW() - INTERVAL 3 DAY),
(104, 'WO-2026-0104', 104, 'Koen De Smet', 104, 'Skoda Octavia 1-ABC-104', 'Airco bijvullen en lekdetectie', 'WAITING_APPROVAL', 'LOW', NULL, 1.00, CURDATE() + INTERVAL 5 DAY, 149.00, NOW() - INTERVAL 4 DAY),
(105, 'WO-2026-0105', 105, 'Bakkerij Voorbeeld BV', 105, 'Peugeot Partner 1-ABC-105', 'Bandenwissel + uitlijning', 'COMPLETED', 'MEDIUM', 'Demo Monteur', 1.00, CURDATE() - INTERVAL 2 DAY, 129.00, NOW() - INTERVAL 6 DAY),
(106, 'WO-2026-0106', 106, 'Els Van Damme', 106, 'Toyota Yaris 1-ABC-106', 'Hybride batterijdiagnose en software-update', 'INVOICED', 'MEDIUM', 'Demo Monteur', 2.00, CURDATE() - INTERVAL 9 DAY, 198.00, NOW() - INTERVAL 11 DAY);

INSERT IGNORE INTO invoices (id, invoice_number, type, customer_id, workorder_id, subtotal, vat_amount, total, payment_status, issue_date, due_date, paid_date, notes) VALUES
(101, 'F-2026-0101', 'factuur', 106, 106, 163.64, 34.36, 198.00, 'betaald', CURDATE() - INTERVAL 8 DAY, CURDATE() + INTERVAL 6 DAY, CURDATE() - INTERVAL 5 DAY, 'Demo factuur'),
(102, 'F-2026-0102', 'factuur', 105, 105, 106.61, 22.39, 129.00, 'open', CURDATE() - INTERVAL 1 DAY, CURDATE() + INTERVAL 13 DAY, NULL, 'Demo factuur'),
(103, 'F-2026-0103', 'factuur', 103, NULL, 495.87, 104.13, 600.00, 'vervallen', CURDATE() - INTERVAL 40 DAY, CURDATE() - INTERVAL 10 DAY, NULL, 'Demo: vervallen factuur voor opvolging');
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
-- GaragePro demo seed, part 4: planning, kasboek, garageregister,
-- vervangwagens, contracten, car hotel, vloot. Fictional data only.

INSERT IGNORE INTO planning_items (id, employee_id, employee_name, workorder_id, title, description, date, start_time, end_time, color, status) VALUES
(101, 101, 'Demo Monteur', 101, 'Jaarlijks onderhoud Golf', 'Olie, filters en remcontrole', CURDATE(), '09:00', '11:00', '#3B82F6', 'bezig'),
(102, 102, 'Lisa Voorbeeld', 103, 'Keuring voorbereiden Clio', 'Distributieriem controleren', CURDATE(), '13:00', '15:00', '#10B981', 'gepland'),
(103, 101, 'Demo Monteur', 104, 'Airco diagnose Focus', 'Lekdetectie', CURDATE() + INTERVAL 1 DAY, '10:00', '12:00', '#F59E0B', 'gepland'),
(104, 102, 'Lisa Voorbeeld', NULL, 'Bandenwissel afleveren', 'Klant verwittigen', CURDATE() + INTERVAL 2 DAY, '08:30', '09:30', '#8B5CF6', 'gepland');

INSERT IGNORE INTO cashbook_entries (id, date, type, amount, description, category, reference, payment_method) VALUES
(101, CURDATE() - INTERVAL 9 DAY, 'in', 198.00, 'Betaling factuur F-2026-0101', 'facturen', 'F-2026-0101', 'overschrijving'),
(102, CURDATE() - INTERVAL 2 DAY, 'uit', 125.84, 'Aankoop banden BEST-2026-0101', 'onderdelen', 'BEST-2026-0101', 'overschrijving'),
(103, CURDATE(), 'in', 45.00, 'Contante verkoop ruitenwissers', 'verkoop', NULL, 'contant'),
(104, CURDATE(), 'uit', 18.50, 'Klein materiaal werkplaats', 'werkplaats', NULL, 'kaart');

INSERT IGNORE INTO garage_register (id, sequence_number, date_in, date_out, license_plate, chassis_number, code, invoice_number, description, is_locked) VALUES
(101, 1, CURDATE() - INTERVAL 9 DAY, CURDATE() - INTERVAL 9 DAY, '1-ABC-106', 'DEMOVIN0000000106', 1, 'F-2026-0101', 'Hybride batterijdiagnose', 1),
(102, 2, CURDATE() - INTERVAL 2 DAY, CURDATE() - INTERVAL 2 DAY, '1-ABC-105', 'DEMOVIN0000000105', 1, 'F-2026-0102', 'Bandenwissel + uitlijning', 1),
(103, 3, CURDATE(), NULL, '1-ABC-101', 'DEMOVIN0000000101', 1, NULL, 'Jaarlijks onderhoud', 0);

INSERT IGNORE INTO replacement_vehicles (id, make, model, license_plate, fuel_type, mileage, status, daily_rate, color, renter, rental_start, rental_end) VALUES
(101, 'Volkswagen', 'Polo', '1-XYZ-201', 'Benzine', 45200, 'beschikbaar', 35.00, 'Wit', NULL, NULL, NULL),
(102, 'Opel', 'Corsa', '1-XYZ-202', 'Benzine', 61800, 'verhuurd', 35.00, 'Grijs', 'Jan Peeters', CURDATE(), CURDATE() + INTERVAL 1 DAY),
(103, 'Toyota', 'Yaris', '1-XYZ-203', 'Hybride', 38900, 'onderhoud', 40.00, 'Blauw', NULL, NULL, NULL);

INSERT IGNORE INTO contracts (id, contract_number, customer_id, customer_name, type, start_date, end_date, amount, frequency, status, auto_invoice, description, auto_renewal) VALUES
(101, 'CON-2026-0101', 101, 'Jan Peeters', 'onderhoud', CURDATE() - INTERVAL 6 MONTH, CURDATE() + INTERVAL 6 MONTH, 29.99, 'maandelijks', 'actief', 1, 'Onderhoudscontract Golf', 1),
(102, 'CON-2026-0102', 104, 'Bakkerij Voorbeeld BV', 'fleet', CURDATE() - INTERVAL 3 MONTH, CURDATE() + INTERVAL 9 MONTH, 249.00, 'maandelijks', 'actief', 1, 'Vlootcontract 3 voertuigen', 1),
(103, 'CON-2026-0103', 103, 'Sofie Janssens', 'stalling', CURDATE() - INTERVAL 1 MONTH, CURDATE() + INTERVAL 11 MONTH, 75.00, 'maandelijks', 'actief', 0, 'Stalling winter', 0);

INSERT IGNORE INTO car_hotel_spots (id, number, type, status, price, customer_name, vehicle_info, occupied_since) VALUES
(101, 'A1', 'binnen', 'bezet', 75.00, 'Sofie Janssens', 'Renault Clio 1-ABC-103', CURDATE() - INTERVAL 1 MONTH),
(102, 'A2', 'binnen', 'vrij', 75.00, NULL, NULL, NULL),
(103, 'B1', 'overdekt', 'gereserveerd', 55.00, 'Pieter Maes', 'Ford Focus 1-ABC-104', NULL),
(104, 'B2', 'buiten', 'vrij', 40.00, NULL, NULL, NULL);

INSERT IGNORE INTO fleet_vehicles (id, make, model, license_plate, year, fuel_type, mileage, status, customer_name, purchase_price, monthly_fuel, monthly_maintenance, monthly_insurance, monthly_depreciation) VALUES
(101, 'Ford', 'Transit', '1-FLT-301', 2023, 'Diesel', 68200, 'actief', 'Bakkerij Voorbeeld BV', 32500.00, 280.00, 95.00, 110.00, 450.00),
(102, 'Volkswagen', 'Caddy', '1-FLT-302', 2024, 'Diesel', 31400, 'actief', 'Bakkerij Voorbeeld BV', 28900.00, 210.00, 70.00, 95.00, 400.00),
(103, 'Peugeot', 'Partner', '1-FLT-303', 2022, 'Diesel', 91700, 'onderhoud', 'Bakkerij Voorbeeld BV', 21400.00, 240.00, 120.00, 85.00, 300.00);
