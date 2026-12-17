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
