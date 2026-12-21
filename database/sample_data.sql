-- Optional demonstration data for PowerGarage.
-- Run only on an empty database: mariadb -u deck -p PowerGarage < database/sample_data.sql
-- Dates are relative to the day the script is loaded.

SET NAMES utf8mb4;
SET @today = CURDATE();

START TRANSACTION;

INSERT INTO customers (id, garage_id, name, phone, email, address, notes) VALUES
  (1, 1, 'Somchai Jaidee', '081-234-5678', 'somchai.jaidee@example.com', '88/12 Sukhumvit Road, Khlong Toei, Bangkok 10110', 'Prefers a call before any extra work.'),
  (2, 1, 'Nattaya Srisuk', '089-555-0142', 'nattaya.s@example.com', '24/5 Ratchada Road, Huai Khwang, Bangkok 10310', ''),
  (3, 1, 'Daniel Carter', '02-123-4567', 'daniel.carter@example.com', '45 Chaeng Watthana Road, Lak Si, Bangkok 10210', 'Fleet vehicle — invoice before payment.'),
  (4, 1, 'Malee Chaiyasit', '086-777-9011', 'malee.c@example.com', '112/8 Sri Nakharin Road, Bang Na, Bangkok 10260', ''),
  (5, 1, 'Anan Pongpan', '084-321-0098', 'anan.p@example.com', '9/1 Phahonyothin Road, Chatuchak, Bangkok 10900', 'Prefers bank transfer.');

INSERT INTO vehicles (id, garage_id, customer_id, plate_no, plate_province, make, model, year, color, vin, mileage, notes) VALUES
  (1, 1, 1, '1กก 1234', 'Bangkok', 'Toyota', 'Corolla Altis', 2020, 'Silver', 'MR053REH205123456', 85200, 'Uses 5W-30 engine oil.'),
  (2, 1, 2, '2ขข 5678', 'Nonthaburi', 'Honda', 'Civic', 2019, 'White', 'MR053REH205654321', 62310, ''),
  (3, 1, 3, '3คค 9012', 'Bangkok', 'Isuzu', 'D-Max', 2021, 'Black', 'MR053REH205987654', 118450, 'Company fleet truck.'),
  (4, 1, 4, '4งง 3456', 'Chonburi', 'Mazda', 'CX-5', 2022, 'Red', 'MR053REH205112233', 43120, ''),
  (5, 1, 5, '5จจ 7890', 'Chiang Mai', 'Ford', 'Ranger', 2018, 'Blue', 'MR053REH205445566', 146800, '');

INSERT INTO orders (id, garage_id, order_no, customer_id, vehicle_id, service_date, mileage_in, complaint, diagnosis, mechanic, status, discount, tax_rate, notes) VALUES
  (1, 1, CONCAT('PG-', DATE_FORMAT(@today, '%Y%m%d'), '-001'), 1, 1, @today, 85200,
   'Brake pedal feels soft and there is a squealing noise when braking. Customer also requested an engine oil change.',
   'Front brake pads were worn. Replaced the pads and resurfaced the discs. Engine oil and filter changed.',
   'Kittipong', 'in_progress', 200.00, 7.00, 'Road test after brake work before handover.'),
  (2, 1, CONCAT('PG-', DATE_FORMAT(@today, '%Y%m%d'), '-002'), 2, 2, @today, 62310,
   'Engine warning light came on and the car idles rough.',
   '', 'Somsak', 'pending', 0.00, 7.00, 'Customer waiting — diagnose first.'),
  (3, 1, CONCAT('PG-', DATE_FORMAT(@today, '%Y%m%d'), '-003'), 3, 3, @today, 118450,
   'Periodic major service.',
   'Completed full major service, replaced filters and fluids. Vehicle road tested.',
   'Kittipong', 'completed', 0.00, 7.00, 'Fleet vehicle billed to company contact.'),
  (4, 1, CONCAT('PG-', DATE_FORMAT(DATE_SUB(@today, INTERVAL 1 DAY), '%Y%m%d'), '-001'), 4, 4, DATE_SUB(@today, INTERVAL 1 DAY), 43120,
   'Air conditioning is not cooling properly.',
   'Found a leaking seal and low refrigerant. Replaced O-ring, evacuated and recharged the system.',
   'Somsak', 'completed', 0.00, 7.00, ''),
  (5, 1, CONCAT('PG-', DATE_FORMAT(DATE_SUB(@today, INTERVAL 2 DAY), '%Y%m%d'), '-001'), 5, 5, DATE_SUB(@today, INTERVAL 2 DAY), 146800,
   'Clutch slipping under acceleration.',
   'Clutch disc worn. Replaced the clutch kit and resurfaced the flywheel.',
   'Kittipong', 'completed', 500.00, 7.00, 'Customer will pay the remaining balance by bank transfer.'),
  (6, 1, CONCAT('PG-', DATE_FORMAT(DATE_SUB(@today, INTERVAL 3 DAY), '%Y%m%d'), '-001'), 2, 2, DATE_SUB(@today, INTERVAL 3 DAY), 62080,
   'Wheel alignment check.',
   'Customer cancelled before the work started.',
   'Somsak', 'cancelled', 0.00, 7.00, ''),
  (7, 1, CONCAT('PG-', DATE_FORMAT(DATE_SUB(@today, INTERVAL 5 DAY), '%Y%m%d'), '-001'), 5, 5, DATE_SUB(@today, INTERVAL 5 DAY), 145100,
   'Battery drains overnight.',
   'Battery failed a load test. Fitted a new 70Ah battery.',
   'Somsak', 'completed', 0.00, 7.00, '');

INSERT INTO order_items (order_id, item_type, description, quantity, unit_price, sort_order) VALUES
  (1, 'labor', 'Front brake pad replacement', 1.00, 1200.00, 0),
  (1, 'labor', 'Engine oil and filter change', 1.00, 650.00, 1),
  (1, 'part', 'Brake pad set — front', 1.00, 2450.00, 2),
  (1, 'part', 'Engine oil 5W-30', 4.50, 320.00, 3),
  (1, 'part', 'Oil filter', 1.00, 450.00, 4),

  (2, 'labor', 'Diagnostic scan', 1.00, 500.00, 0),

  (3, 'labor', 'Major periodic service', 1.00, 2800.00, 0),
  (3, 'labor', 'Automatic transmission fluid change', 1.00, 900.00, 1),
  (3, 'part', 'Engine oil 10W-30', 6.50, 280.00, 2),
  (3, 'part', 'Oil filter', 1.00, 520.00, 3),
  (3, 'part', 'Air filter', 1.00, 680.00, 4),
  (3, 'part', 'Fuel filter', 1.00, 850.00, 5),
  (3, 'part', 'Transmission fluid', 4.00, 420.00, 6),

  (4, 'labor', 'A/C leak test and recharge', 1.00, 1800.00, 0),
  (4, 'part', 'A/C O-ring set', 1.00, 350.00, 1),
  (4, 'part', 'Refrigerant R134a', 0.70, 900.00, 2),

  (5, 'labor', 'Clutch replacement', 1.00, 3500.00, 0),
  (5, 'part', 'Clutch kit', 1.00, 7800.00, 1),
  (5, 'part', 'Flywheel resurfacing', 1.00, 1200.00, 2),

  (6, 'labor', 'Wheel alignment', 1.00, 800.00, 0),

  (7, 'labor', 'Battery test and replacement', 1.00, 300.00, 0),
  (7, 'part', 'Battery 12V 70Ah', 1.00, 3200.00, 1);

INSERT INTO payments (order_id, paid_at, amount, method, reference, note) VALUES
  (3, @today, 9897.50, 'cash', '', 'Paid in full at collection'),
  (4, DATE_SUB(@today, INTERVAL 1 DAY), 2974.60, 'transfer', 'TRX-584120', ''),
  (5, DATE_SUB(@today, INTERVAL 2 DAY), 6000.00, 'transfer', 'TRX-584097', 'Deposit'),
  (7, DATE_SUB(@today, INTERVAL 5 DAY), 3745.00, 'card', 'CARD-2188', 'Paid in full');

COMMIT;
