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
(101, 1, CURDATE() - INTERVAL 9 DAY, CURDATE() - INTERVAL 9 DAY, '1-ABC-106', 'JTDKB20U000000106', 1, 'F-2026-0101', 'Hybride batterijdiagnose', 1),
(102, 2, CURDATE() - INTERVAL 2 DAY, CURDATE() - INTERVAL 2 DAY, '1-ABC-105', 'VF3YBBMFB00000105', 1, 'F-2026-0102', 'Bandenwissel + uitlijning', 1),
(103, 3, CURDATE(), NULL, '1-ABC-101', 'WVWZZZ1KZAW000101', 1, NULL, 'Jaarlijks onderhoud', 0);

INSERT IGNORE INTO replacement_vehicles (id, make, model, license_plate, fuel_type, mileage, status, daily_rate, color, renter, rental_start, rental_end) VALUES
(101, 'Volkswagen', 'Polo', '1-XYZ-201', 'Benzine', 45200, 'beschikbaar', 35.00, 'Wit', NULL, NULL, NULL),
(102, 'Opel', 'Corsa', '1-XYZ-202', 'Benzine', 61800, 'verhuurd', 35.00, 'Grijs', 'Jan Peeters', CURDATE(), CURDATE() + INTERVAL 1 DAY),
(103, 'Toyota', 'Yaris', '1-XYZ-203', 'Hybride', 38900, 'onderhoud', 40.00, 'Blauw', NULL, NULL, NULL);

INSERT IGNORE INTO contracts (id, contract_number, customer_id, customer_name, type, start_date, end_date, amount, frequency, status, auto_invoice, description, auto_renewal) VALUES
(101, 'CON-2026-0101', 101, 'Jan Peeters', 'onderhoud', CURDATE() - INTERVAL 6 MONTH, CURDATE() + INTERVAL 6 MONTH, 29.99, 'maandelijks', 'actief', 1, 'Onderhoudscontract Golf', 1),
(102, 'CON-2026-0102', 105, 'Bakkerij Voorbeeld BV', 'fleet', CURDATE() - INTERVAL 3 MONTH, CURDATE() + INTERVAL 9 MONTH, 249.00, 'maandelijks', 'actief', 1, 'Vlootcontract 3 voertuigen', 1),
(103, 'CON-2026-0103', 103, 'Transport Demo BV', 'stalling', CURDATE() - INTERVAL 1 MONTH, CURDATE() + INTERVAL 11 MONTH, 75.00, 'maandelijks', 'actief', 0, 'Stalling winter', 0);

INSERT IGNORE INTO car_hotel_spots (id, number, type, status, price, customer_name, vehicle_info, occupied_since) VALUES
(101, 'A1', 'binnen', 'bezet', 75.00, 'Sofie Janssens', 'Renault Clio 1-ABC-103', CURDATE() - INTERVAL 1 MONTH),
(102, 'A2', 'binnen', 'vrij', 75.00, NULL, NULL, NULL),
(103, 'B1', 'overdekt', 'gereserveerd', 55.00, 'Pieter Maes', 'Ford Focus 1-ABC-104', NULL),
(104, 'B2', 'buiten', 'vrij', 40.00, NULL, NULL, NULL);

INSERT IGNORE INTO fleet_vehicles (id, make, model, license_plate, year, fuel_type, mileage, status, customer_name, purchase_price, monthly_fuel, monthly_maintenance, monthly_insurance, monthly_depreciation) VALUES
(101, 'Ford', 'Transit', '1-FLT-301', 2023, 'Diesel', 68200, 'actief', 'Bakkerij Voorbeeld BV', 32500.00, 280.00, 95.00, 110.00, 450.00),
(102, 'Volkswagen', 'Caddy', '1-FLT-302', 2024, 'Diesel', 31400, 'actief', 'Bakkerij Voorbeeld BV', 28900.00, 210.00, 70.00, 95.00, 400.00),
(103, 'Peugeot', 'Partner', '1-FLT-303', 2022, 'Diesel', 91700, 'onderhoud', 'Bakkerij Voorbeeld BV', 21400.00, 240.00, 120.00, 85.00, 300.00);
