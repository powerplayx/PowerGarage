#!/usr/bin/env php
<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Import the old NES Auto Shop POS into PowerGarage
|--------------------------------------------------------------------------
| The source database is local_nesautoshop (or --source-db). Only bills whose
| rec_owner is nes_auto_shop are imported. Duplicate bill header rows are
| collapsed by bill_id, keeping the earliest runno. Detail rows with flag D
| are excluded. Mileage-note lines are converted to orders.mileage_in.
|
| The old POS mostly did not record payments. Imported bills are archived as
| completed and fully paid, as requested. Historical bill flags, paid amounts,
| bill IDs and totals are recorded in the order's internal notes.
|
| Usage (initial import, manager password is required):
|   NES_MANAGER_PASSWORD='...' php database/import_nes_autoshop.php \
|       --manager-email=manager@example.com --manager-name='Shop Manager'
|
| Re-import missing old bills into an existing garage (no manager password):
|   php database/import_nes_autoshop.php --reimport
|   php database/import_nes_autoshop.php --reimport --bill-no=NES-13097
|   php database/import_nes_autoshop.php --reimport --bill-id=<old bill id>
|
| Options:
|   --source-db=NAME       Old database (default local_nesautoshop)
|   --shop=NAME            rec_owner / shop_name (default nes_auto_shop)
|   --manager-email=EMAIL  Manager login email (default: old shop email)
|   --manager-name=NAME    Manager display name (default: NES Auto Shop Manager)
|   --manager-password=PW  Or use NES_MANAGER_PASSWORD
|   --invoice-prefix=PREFIX (default NES)
|   --reimport             Re-import bills missing from an existing garage
|   --bill-id=ID           Re-import only this old bill ID (implies --reimport)
|   --bill-no=RUNNO        Re-import only this old bill number (implies --reimport)
*/

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'CLI only';
    exit(1);
}

ini_set('memory_limit', '1024M');
require __DIR__ . '/../config.php';
require __DIR__ . '/../app/db.php';
require __DIR__ . '/../app/helpers.php';

date_default_timezone_set(PG_TIMEZONE);

$options = getopt('', [
    'source-db::',
    'shop::',
    'manager-email::',
    'manager-name::',
    'manager-password::',
    'invoice-prefix::',
    'reimport',
    'bill-id::',
    'bill-no::',
    'help',
]);

if (isset($options['help'])) {
    echo "Usage: NES_MANAGER_PASSWORD='...' php database/import_nes_autoshop.php [options]\n";
    echo "Initial import options: --source-db, --shop, --manager-email, --manager-name, --manager-password, --invoice-prefix\n";
    echo "Re-import options: --reimport, --bill-id=ID, --bill-no=RUNNO (no manager password needed)\n";
    exit(0);
}

$sourceDbName = trim((string) ($options['source-db'] ?? 'local_nesautoshop'));
$shopName = trim((string) ($options['shop'] ?? 'nes_auto_shop'));
$managerName = trim((string) ($options['manager-name'] ?? 'NES Auto Shop Manager'));
$managerPassword = (string) ($options['manager-password'] ?? getenv('NES_MANAGER_PASSWORD') ?: '');
$invoicePrefix = trim((string) ($options['invoice-prefix'] ?? 'NES'));
$reimport = isset($options['reimport']);
$billIdFilter = strtolower(trim((string) ($options['bill-id'] ?? '')));
$billNoFilter = trim((string) ($options['bill-no'] ?? ''));
if ($billNoFilter !== '' && preg_match('/^NES-/i', $billNoFilter) === 1) {
    $billNoFilter = substr($billNoFilter, 4);
}
if ($billIdFilter !== '' || $billNoFilter !== '') {
    $reimport = true;
}

if ($sourceDbName === '' || $shopName === '') {
    fwrite(STDERR, "Source database and shop name are required.\n");
    exit(1);
}
if ($sourceDbName === PG_DB_NAME) {
    fwrite(STDERR, "The source database and target database must be different.\n");
    exit(1);
}
if (!$reimport) {
    if ($managerPassword === '') {
        fwrite(STDERR, "Set NES_MANAGER_PASSWORD or pass --manager-password.\n");
        exit(1);
    }
    if (strlen($managerPassword) < 8 || !preg_match('/[A-Za-z]/', $managerPassword) || !preg_match('/\d/', $managerPassword)) {
        fwrite(STDERR, "The manager password must have 8+ characters, including a letter and a number.\n");
        exit(1);
    }
}

function pg_import_text(?string $value, int $maxLength = 0): string
{
    $value = html_entity_decode(strip_tags((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $value = preg_replace('/\s+/u', ' ', $value) ?? $value;
    $value = trim($value);
    if ($maxLength > 0 && mb_strlen($value) > $maxLength) {
        $value = mb_substr($value, 0, $maxLength);
    }
    return $value;
}

function pg_import_note(?string $value): string
{
    $value = html_entity_decode(strip_tags((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $value = str_replace(["\r\n", "\r"], "\n", $value);
    return trim($value);
}

function pg_import_code(?string $value): string
{
    $value = pg_import_text($value, 30);
    return preg_replace('/\s+/u', ' ', $value) ?? $value;
}

function pg_import_label(?string $value): string
{
    $value = pg_import_text($value, 150);
    return $value !== '' ? $value : 'Unknown customer';
}

function pg_money(float $value): float
{
    return round($value, 2);
}

$sourceHost = (string) (getenv('NES_SOURCE_DB_HOST') ?: PG_DB_HOST);
$sourcePort = (string) (getenv('NES_SOURCE_DB_PORT') ?: PG_DB_PORT);
$sourceUser = (string) (getenv('NES_SOURCE_DB_USER') ?: PG_DB_USER);
$sourcePassEnv = getenv('NES_SOURCE_DB_PASS');
$sourcePass = $sourcePassEnv !== false ? (string) $sourcePassEnv : PG_DB_PASS;

try {
    $source = new PDO(
        sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $sourceHost, $sourcePort, $sourceDbName),
        $sourceUser,
        $sourcePass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (Throwable $e) {
    fwrite(STDERR, "Cannot connect to the source database: " . $e->getMessage() . "\n");
    exit(1);
}

$shopStmt = $source->prepare('SELECT * FROM tb_pos_shop WHERE shop_name = ? LIMIT 1');
$shopStmt->execute([$shopName]);
$shop = $shopStmt->fetch();
if (!$shop) {
    fwrite(STDERR, "Shop not found in tb_pos_shop: {$shopName}\n");
    exit(1);
}

$managerEmail = strtolower(trim((string) ($options['manager-email'] ?? $shop['shop_email'] ?? '')));
$garageEmail = strtolower(trim((string) ($shop['shop_email'] ?? '')));
if (!$reimport && !filter_var($managerEmail, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "The manager email is invalid: {$managerEmail}\n");
    exit(1);
}
if ($managerName === '') {
    $managerName = 'NES Auto Shop Manager';
}

$garageName = $shopName;
$garagePhone = pg_import_text((string) ($shop['shop_phone'] ?? ''), 50);
$garageAddress = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) ($shop['shop_addr'] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
$shopEmail = $garageEmail !== '' ? $garageEmail : $managerEmail;

$target = db();
$garageId = 0;
if ($reimport) {
    $garageStmt = $target->prepare('SELECT id FROM garages WHERE name = ? ORDER BY id ASC LIMIT 1');
    $garageStmt->execute([$garageName]);
    $garageId = (int) $garageStmt->fetchColumn();
    if ($garageId <= 0) {
        fwrite(STDERR, "No existing garage named {$garageName} was found. Re-import needs an existing garage.\n");
        exit(1);
    }
} else {
    if ($target->query('SELECT COUNT(*) FROM garages WHERE name = ' . $target->quote($garageName))->fetchColumn() > 0) {
        fwrite(STDERR, "A garage named {$garageName} already exists in the target database. Use --reimport to add missing old bills. Nothing was imported.\n");
        exit(1);
    }
    $userStmt = $target->prepare('SELECT COUNT(*) FROM users WHERE email = ?');
    $userStmt->execute([$managerEmail]);
    if ((int) $userStmt->fetchColumn() > 0) {
        fwrite(STDERR, "A user with email {$managerEmail} already exists in the target database. Nothing was imported.\n");
        exit(1);
    }
}

$billSql = "SELECT b.bill_id, b.runno, b.customer_name, b.customer_code, b.bill_create_dt,
                   b.bill_total, b.paid, b.paid_by_card, b.bill_flag, b.bill_create_by, b.notes
            FROM tb_pos_bill b
            JOIN (
                SELECT bill_id, MIN(runno) AS keep_runno
                FROM tb_pos_bill
                WHERE rec_owner = ?
                GROUP BY bill_id
            ) k ON k.keep_runno = b.runno
            ORDER BY b.bill_create_dt ASC, b.runno ASC";
$billStmt = $source->prepare($billSql);
$billStmt->execute([$shopName]);
$bills = $billStmt->fetchAll();

$detailSql = "SELECT bill_id, runno, description, qty, price
              FROM tb_pos_bill_detail
              WHERE rec_owner = ? AND flag = 'A'
              ORDER BY bill_id ASC, runno ASC";
$detailStmt = $source->prepare($detailSql);
$detailStmt->execute([$shopName]);
$detailsByBill = [];
while ($row = $detailStmt->fetch()) {
    $detailsByBill[(string) $row['bill_id']][] = $row;
}

$sourceBillCount = count($bills);
if ($sourceBillCount === 0) {
    fwrite(STDERR, "No bills found for {$shopName}.\n");
    exit(1);
}

// Determine the most recent non-empty customer label for every plate/code.
$ownerLabelByCode = [];
$blankCodeLabels = [];
foreach ($bills as $bill) {
    $code = pg_import_code((string) ($bill['customer_code'] ?? ''));
    $label = pg_import_label((string) ($bill['customer_name'] ?? ''));
    if ($code !== '') {
        if ($label !== 'Unknown customer') {
            $ownerLabelByCode[$code] = $label;
        } elseif (!isset($ownerLabelByCode[$code])) {
            $ownerLabelByCode[$code] = $code;
        }
    } else {
        $blankCodeLabels[$label] = true;
    }
}
foreach ($ownerLabelByCode as $code => $label) {
    if ($label === 'Unknown customer' || $label === '') {
        $ownerLabelByCode[$code] = $code;
    }
}

$customerLabels = array_unique(array_merge(array_values($ownerLabelByCode), array_keys($blankCodeLabels)));

$billCount = $sourceBillCount;
if ($billIdFilter !== '' || $billNoFilter !== '') {
    $bills = array_values(array_filter($bills, static function (array $bill) use ($billIdFilter, $billNoFilter): bool {
        if ($billIdFilter !== '' && strtolower((string) $bill['bill_id']) !== $billIdFilter) {
            return false;
        }
        if ($billNoFilter !== '' && (string) $bill['runno'] !== $billNoFilter) {
            return false;
        }
        return true;
    }));
    if (!$bills) {
        fwrite(STDERR, "No source bill matches the requested bill filter.\n");
        exit(1);
    }
    $billCount = count($bills);
}

$target->beginTransaction();
try {
    $now = date('Y-m-d H:i:s');
    $expiresAt = date('Y-m-d', strtotime('+' . PG_TRIAL_DAYS . ' days'));

    if (!$reimport) {
        $stmt = $target->prepare(
            'INSERT INTO garages (name, phone, email, address, verified_at, expires_at) VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$garageName, $garagePhone, $shopEmail, $garageAddress !== '' ? $garageAddress : null, $now, $expiresAt]);
        $garageId = (int) $target->lastInsertId();

        seed_garage_settings($garageId, $garageName, $garagePhone, $shopEmail, $garageAddress);
        save_setting('business_name', $garageName, $garageId);
        save_setting('business_phone', $garagePhone, $garageId);
        save_setting('business_email', $shopEmail, $garageId);
        save_setting('business_address', $garageAddress, $garageId);
        save_setting('tax_id', pg_import_text((string) ($shop['shop_tax_id'] ?? ''), 40), $garageId);
        save_setting('tax_rate', (string) max(0.0, (float) ($shop['shop_vat'] ?? 0)), $garageId);
        save_setting('invoice_prefix', $invoicePrefix !== '' ? $invoicePrefix : 'NES', $garageId);
        save_setting('currency_symbol', '฿', $garageId);
        save_setting('default_paper', 'A4', $garageId);
        save_setting('invoice_footer', 'Thank you for choosing ' . $garageName . '. Please keep this invoice for your records.', $garageId);

        $stmt = $target->prepare(
            'INSERT INTO users (garage_id, name, email, password_hash, role, is_active, email_verified_at)
             VALUES (?, ?, ?, ?, \'manager\', 1, ?)'
        );
        $stmt->execute([
            $garageId,
            $managerName,
            $managerEmail,
            password_hash($managerPassword, PASSWORD_DEFAULT),
            $now,
        ]);
    }

    $customerIds = [];
    $vehicleIdsByCode = [];
    $vehicleCustomerIdsByCode = [];
    $vehicleIdsByUnknownLabel = [];
    $createdCustomers = 0;
    $createdVehicles = 0;

    if ($reimport) {
        $existingCustomerIdsByName = [];
        $existingCustomerStmt = $target->prepare(
            "SELECT c.id, c.name FROM customers c
             WHERE c.garage_id = ?
             ORDER BY (c.notes LIKE 'Imported from NES Auto Shop POS.%') DESC, c.id ASC"
        );
        $existingCustomerStmt->execute([$garageId]);
        while ($row = $existingCustomerStmt->fetch()) {
            $name = (string) $row['name'];
            if (!isset($existingCustomerIdsByName[$name])) {
                $existingCustomerIdsByName[$name] = (int) $row['id'];
            }
        }

        $existingVehicleByPlate = [];
        $existingVehicleStmt = $target->prepare(
            "SELECT v.id, v.customer_id, v.plate_no FROM vehicles v
             JOIN customers c ON c.id = v.customer_id
             WHERE v.garage_id = ?
             ORDER BY (c.notes LIKE 'Imported from NES Auto Shop POS.%') DESC, v.id ASC"
        );
        $existingVehicleStmt->execute([$garageId]);
        while ($row = $existingVehicleStmt->fetch()) {
            $plate = (string) $row['plate_no'];
            if (!isset($existingVehicleByPlate[$plate])) {
                $existingVehicleByPlate[$plate] = $row;
            }
        }

        $customerStmt = $target->prepare(
            'INSERT INTO customers (garage_id, name, phone, email, notes) VALUES (?, ?, \'\', \'\', ?)'
        );
        $vehicleStmt = $target->prepare(
            'INSERT INTO vehicles (garage_id, customer_id, plate_no, plate_province, make, model, color, notes)
             VALUES (?, ?, ?, \'\', \'\', \'\', \'\', ?)'
        );

        $ensureCustomer = static function (string $label) use (
            $target,
            $garageId,
            $existingCustomerIdsByName,
            &$customerIds,
            &$createdCustomers,
            $customerStmt
        ): int {
            if (isset($customerIds[$label])) {
                return (int) $customerIds[$label];
            }
            if (isset($existingCustomerIdsByName[$label])) {
                return $customerIds[$label] = (int) $existingCustomerIdsByName[$label];
            }
            $customerStmt->execute([$garageId, $label, 'Imported from NES Auto Shop POS.']);
            $createdCustomers++;
            return $customerIds[$label] = (int) $target->lastInsertId();
        };

        foreach ($ownerLabelByCode as $code => $label) {
            if (isset($existingVehicleByPlate[$code])) {
                $vehicleIdsByCode[$code] = (int) $existingVehicleByPlate[$code]['id'];
                $vehicleCustomerIdsByCode[$code] = (int) $existingVehicleByPlate[$code]['customer_id'];
                continue;
            }
            $customerId = $ensureCustomer($label);
            $vehicleStmt->execute([$garageId, $customerId, $code, 'Imported from NES Auto Shop POS.']);
            $vehicleIdsByCode[$code] = (int) $target->lastInsertId();
            $vehicleCustomerIdsByCode[$code] = $customerId;
            $createdVehicles++;
        }

        $unknownLookup = $target->prepare(
            "SELECT id FROM vehicles WHERE garage_id = ? AND customer_id = ? AND plate_no = 'UNKNOWN' ORDER BY id ASC LIMIT 1"
        );
        foreach (array_keys($blankCodeLabels) as $label) {
            $customerId = $ensureCustomer($label);
            $unknownLookup->execute([$garageId, $customerId]);
            $vehicleId = (int) $unknownLookup->fetchColumn();
            if ($vehicleId <= 0) {
                $vehicleStmt->execute([$garageId, $customerId, 'UNKNOWN', 'Imported from NES Auto Shop POS.']);
                $vehicleId = (int) $target->lastInsertId();
                $createdVehicles++;
            }
            $vehicleIdsByUnknownLabel[$label] = $vehicleId;
        }

        $importedCustomers = $createdCustomers;
        $importedVehicles = $createdVehicles;
    } else {
        $customerIds = [];
        $customerStmt = $target->prepare(
            'INSERT INTO customers (garage_id, name, phone, email, notes) VALUES (?, ?, \'\', \'\', ?)'
        );
        foreach ($customerLabels as $label) {
            $customerStmt->execute([$garageId, $label, 'Imported from NES Auto Shop POS.']);
            $customerIds[$label] = (int) $target->lastInsertId();
        }

        $vehicleStmt = $target->prepare(
            'INSERT INTO vehicles (garage_id, customer_id, plate_no, plate_province, make, model, color, notes)
             VALUES (?, ?, ?, \'\', \'\', \'\', \'\', ?)'
        );
        foreach ($ownerLabelByCode as $code => $label) {
            if (!isset($customerIds[$label])) {
                throw new RuntimeException('Missing customer for plate ' . $code);
            }
            $vehicleStmt->execute([$garageId, $customerIds[$label], $code, 'Imported from NES Auto Shop POS.']);
            $vehicleIdsByCode[$code] = (int) $target->lastInsertId();
            $vehicleCustomerIdsByCode[$code] = (int) $customerIds[$label];
        }
        foreach (array_keys($blankCodeLabels) as $label) {
            if (!isset($customerIds[$label])) {
                throw new RuntimeException('Missing customer for blank plate label ' . $label);
            }
            $vehicleStmt->execute([$garageId, $customerIds[$label], 'UNKNOWN', 'Imported from NES Auto Shop POS.']);
            $vehicleIdsByUnknownLabel[$label] = (int) $target->lastInsertId();
        }

        $importedCustomers = count($customerIds);
        $importedVehicles = count($vehicleIdsByCode) + count($vehicleIdsByUnknownLabel);
    }

    $orderStmt = $target->prepare(
        'INSERT INTO orders (garage_id, order_no, customer_id, vehicle_id, service_date, mileage_in,
                             complaint, diagnosis, mechanic, status, discount, tax_rate, notes)
         VALUES (?, ?, ?, ?, ?, ?, NULL, NULL, \'\', \'completed\', ?, 0, ?)'
    );
    $itemStmt = $target->prepare(
        'INSERT INTO order_items (order_id, item_type, description, quantity, unit_price, sort_order)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $paymentStmt = $target->prepare(
        'INSERT INTO payments (order_id, paid_at, amount, method, reference, note)
         VALUES (?, ?, ?, \'other\', \'NES-POS\', ?)'
    );

    $existingOrderNos = [];
    if ($reimport) {
        $existingOrderStmt = $target->prepare('SELECT order_no FROM orders WHERE garage_id = ?');
        $existingOrderStmt->execute([$garageId]);
        while ($row = $existingOrderStmt->fetch()) {
            $existingOrderNos[(string) $row['order_no']] = true;
        }
    }

    $importedOrders = 0;
    $importedItems = 0;
    $importedPayments = 0;
    $skippedOrders = 0;
    $invoiceTotal = 0.0;
    $adjustedBills = 0;
    $negativeBills = 0;
    $noDetailBills = 0;

    foreach ($bills as $bill) {
        $billId = (string) $bill['bill_id'];
        $orderNo = 'NES-' . (string) $bill['runno'];
        if ($reimport && isset($existingOrderNos[$orderNo])) {
            $skippedOrders++;
            continue;
        }
        $code = pg_import_code((string) ($bill['customer_code'] ?? ''));
        $originalLabel = pg_import_label((string) ($bill['customer_name'] ?? ''));

        if ($code !== '') {
            $ownerLabel = $ownerLabelByCode[$code] ?? $code;
            $vehicleId = $vehicleIdsByCode[$code] ?? 0;
            $customerId = $vehicleCustomerIdsByCode[$code] ?? 0;
        } else {
            $ownerLabel = $originalLabel;
            $vehicleId = $vehicleIdsByUnknownLabel[$ownerLabel] ?? 0;
            $customerId = $customerIds[$ownerLabel] ?? 0;
        }
        if ($vehicleId <= 0 || $customerId <= 0) {
            throw new RuntimeException('Missing vehicle/customer for bill ' . $billId);
        }

        $serviceDate = substr((string) ($bill['bill_create_dt'] ?? ''), 0, 10);
        if (!valid_date($serviceDate)) {
            $serviceDate = date('Y-m-d');
        }

        $items = [];
        $itemSum = 0.0;
        $mileage = null;
        $detailRows = $detailsByBill[$billId] ?? [];
        if (!$detailRows) {
            $noDetailBills++;
        }
        foreach ($detailRows as $detail) {
            $rawDescription = (string) ($detail['description'] ?? '');
            if (str_contains($rawDescription, 'เลขไมล์')) {
                if (preg_match('/เลขไมล์[^\d]*([\d,]+)/u', $rawDescription, $matches) === 1) {
                    $value = (int) str_replace(',', '', $matches[1]);
                    if ($value > 0 && ($mileage === null || $value > $mileage)) {
                        $mileage = $value;
                    }
                }
                continue;
            }
            $description = pg_import_text($rawDescription, 255);
            if ($description === '') {
                $description = 'Legacy item';
            }
            $quantity = round((float) ($detail['qty'] ?? 0), 2);
            $price = round((float) ($detail['price'] ?? 0), 2);
            $isLabor = preg_match('/ค่าแรง|ค่าบริการ|ค่าซ่อม|เจียร์/u', $description) === 1;
            $items[] = [
                'type' => $isLabor ? 'labor' : 'part',
                'description' => $description,
                'quantity' => $quantity,
                'price' => $price,
            ];
            $itemSum += $quantity * $price;
        }
        $itemSum = pg_money($itemSum);

        $oldTotal = pg_money((float) ($bill['bill_total'] ?? 0));
        $isNegativeTotal = $oldTotal < 0;
        if ($isNegativeTotal) {
            $negativeBills++;
        }
        $targetTotal = $isNegativeTotal ? 0.0 : $oldTotal;

        $discount = 0.0;
        $wasAdjusted = false;
        if ($targetTotal < $itemSum - 0.004) {
            $discount = pg_money($itemSum - $targetTotal);
            $wasAdjusted = true;
        } elseif ($targetTotal > $itemSum + 0.004) {
            if (!($isNegativeTotal && $itemSum < 0)) {
                $difference = pg_money($targetTotal - $itemSum);
                $items[] = [
                    'type' => 'part',
                    'description' => 'Legacy bill total adjustment (NES POS)',
                    'quantity' => 1.0,
                    'price' => $difference,
                ];
                $itemSum = pg_money($itemSum + $difference);
                $wasAdjusted = true;
            }
        }
        if ($wasAdjusted) {
            $adjustedBills++;
        }

        $oldPaid = pg_money((float) ($bill['paid'] ?? 0) + (float) ($bill['paid_by_card'] ?? 0));
        $noteParts = [
            'Imported from NES Auto Shop POS.',
            'Original bill ID: ' . $billId,
            'Original bill no: ' . (string) $bill['runno'] . '; original status: ' . (string) ($bill['bill_flag'] ?? '')
                . '; original total: ' . number_format($oldTotal, 2, '.', '')
                . '; original paid: ' . number_format($oldPaid, 2, '.', ''),
        ];
        if ($code !== '' && $ownerLabel !== $originalLabel) {
            $noteParts[] = 'Original customer label: ' . $originalLabel;
        }
        if ($isNegativeTotal) {
            $noteParts[] = 'The original bill had a negative total; it is archived with a zero total because a negative invoice total is not supported.';
        }
        $oldNotes = pg_import_note((string) ($bill['notes'] ?? ''));
        if ($oldNotes !== '') {
            $noteParts[] = "Original bill note:\n" . $oldNotes;
        }
        $orderNote = mb_substr(implode("\n", $noteParts), 0, 5000);

        $orderStmt->execute([
            $garageId,
            $orderNo,
            $customerId,
            $vehicleId,
            $serviceDate,
            $mileage,
            $discount,
            $orderNote,
        ]);
        $orderId = (int) $target->lastInsertId();
        $importedOrders++;
        $invoiceTotal += $targetTotal;

        foreach ($items as $index => $item) {
            $itemStmt->execute([
                $orderId,
                $item['type'],
                $item['description'],
                $item['quantity'],
                $item['price'],
                $index,
            ]);
            $importedItems++;
        }

        if ($targetTotal > 0.004) {
            $paymentStmt->execute([
                $orderId,
                $serviceDate,
                $targetTotal,
                'Archived bill imported from NES Auto Shop POS' . ($oldPaid > 0.004 ? '; old POS recorded paid ' . number_format($oldPaid, 2, '.', '') : '') . '.',
            ]);
            $importedPayments++;
        }
    }

    $target->commit();

    if ($reimport) {
        echo "Re-imported into existing garage: {$garageName} (id {$garageId})\n";
        echo "Source bills: {$sourceBillCount} unique; selected: {$billCount}\n";
        echo "Orders re-imported: {$importedOrders}; skipped existing: {$skippedOrders}\n";
        echo "Items: {$importedItems}; payments: {$importedPayments}\n";
        echo "Customers created: {$importedCustomers}; vehicles created: {$importedVehicles}\n";
        echo 'Archived invoice total: ' . number_format($invoiceTotal, 2, '.', '') . "\n";
        echo "Bills with total adjustments: {$adjustedBills}; negative old totals: {$negativeBills}; bills without active details: {$noDetailBills}\n";
    } else {
        echo "Imported garage: {$garageName} (id {$garageId})\n";
        echo "Manager: {$managerName} <{$managerEmail}>\n";
        echo "Verified: {$now}; expires: {$expiresAt}\n";
        echo "Source bills: {$sourceBillCount} unique (after duplicate removal)\n";
        echo "Orders: {$importedOrders}; items: {$importedItems}; payments: {$importedPayments}\n";
        echo "Customers: {$importedCustomers}; vehicles: {$importedVehicles}\n";
        echo 'Archived invoice total: ' . number_format($invoiceTotal, 2, '.', '') . "\n";
        echo "Bills with total adjustments: {$adjustedBills}; negative old totals: {$negativeBills}; bills without active details: {$noDetailBills}\n";
    }
} catch (Throwable $e) {
    if ($target->inTransaction()) {
        $target->rollBack();
    }
    fwrite(STDERR, 'Import failed: ' . $e->getMessage() . "\n");
    exit(1);
}
