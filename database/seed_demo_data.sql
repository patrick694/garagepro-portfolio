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

INSERT IGNORE INTO workorders (id, workorder_number, customer_id, customer_name, vehicle_id, vehicle_info, description, status, priority, assigned_to, monteur_name, estimated_hours, planned_date, estimated_cost, completed_date, pending_approval, created_at) VALUES
(101, 'WO-2026-0101', 101, 'Jan Peeters', 101, 'Volkswagen Golf 1-ABC-101', 'Jaarlijks onderhoud: olie, filters en remcontrole', 'IN_PROGRESS', 'MEDIUM', 101, 'Demo Monteur', 2.50, CURDATE(), 289.00, NULL, 0, NOW() - INTERVAL 1 DAY),
(102, 'WO-2026-0102', 102, 'Marie Janssens', 102, 'Renault Clio 1-ABC-102', 'Remblokken vooraan vervangen, piepend geluid bij remmen', 'WAITING_PARTS', 'HIGH', 101, 'Demo Monteur', 1.50, CURDATE() + INTERVAL 1 DAY, 215.00, NULL, 0, NOW() - INTERVAL 2 DAY),
(103, 'WO-2026-0103', 103, 'Transport Demo BV', 103, 'Mercedes Sprinter 1-ABC-103', 'Keuring voorbereiden + distributieriem controleren', 'OPEN', 'MEDIUM', NULL, NULL, 3.00, CURDATE() + INTERVAL 3 DAY, 450.00, NULL, 0, NOW() - INTERVAL 3 DAY),
(104, 'WO-2026-0104', 104, 'Koen De Smet', 104, 'Skoda Octavia 1-ABC-104', 'Airco bijvullen en lekdetectie', 'WAITING_APPROVAL', 'LOW', 102, 'Lisa Voorbeeld', 1.00, CURDATE() + INTERVAL 5 DAY, 149.00, NULL, 1, NOW() - INTERVAL 4 DAY),
(105, 'WO-2026-0105', 105, 'Bakkerij Voorbeeld BV', 105, 'Peugeot Partner 1-ABC-105', 'Bandenwissel + uitlijning', 'COMPLETED', 'MEDIUM', 102, 'Lisa Voorbeeld', 1.00, CURDATE() - INTERVAL 2 DAY, 244.90, CURDATE() - INTERVAL 2 DAY, 0, NOW() - INTERVAL 6 DAY),
(106, 'WO-2026-0106', 106, 'Els Van Damme', 106, 'Toyota Yaris 1-ABC-106', 'Hybride batterijdiagnose en software-update', 'INVOICED', 'MEDIUM', 101, 'Demo Monteur', 2.00, CURDATE() - INTERVAL 9 DAY, 196.63, CURDATE() - INTERVAL 9 DAY, 0, NOW() - INTERVAL 11 DAY);

INSERT IGNORE INTO invoices (id, invoice_number, type, customer_id, workorder_id, subtotal, vat_amount, total, payment_status, issue_date, due_date, paid_date, notes) VALUES
(101, 'F-2026-0101', 'factuur', 106, 106, 162.50, 34.13, 196.63, 'betaald', CURDATE() - INTERVAL 8 DAY, CURDATE() + INTERVAL 6 DAY, CURDATE() - INTERVAL 5 DAY, 'Demo factuur'),
(102, 'F-2026-0102', 'factuur', 105, 105, 244.90, 51.43, 296.33, 'open', CURDATE() - INTERVAL 1 DAY, CURDATE() + INTERVAL 13 DAY, NULL, 'Demo factuur'),
(103, 'F-2026-0103', 'factuur', 103, NULL, 495.87, 104.13, 600.00, 'vervallen', CURDATE() - INTERVAL 40 DAY, CURDATE() - INTERVAL 10 DAY, NULL, 'Demo: vervallen factuur voor opvolging');
