<?php
declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';
require_tenant_user();
require_permission('manage_operations');

$garageId = tenant_garage_id();
$id = request_id();
$isEdit = $id > 0;
$order = null;
$existingItems = [];

if ($isEdit) {
    $order = get_order($id);
    if (!$order) {
        abort_not_found('Repair order not found', 'This repair order no longer exists.');
    }
    $existingItems = get_order_items($id);
}

$stmt = db()->prepare('SELECT id, name, phone FROM customers WHERE garage_id = ? ORDER BY name ASC, id ASC');
$stmt->execute([$garageId]);
$customers = $stmt->fetchAll();
$stmt = db()->prepare(
    'SELECT id, customer_id, plate_no, plate_province, make, model, year, mileage
     FROM vehicles WHERE garage_id = ? ORDER BY plate_no ASC, id ASC'
);
$stmt->execute([$garageId]);
$vehicles = $stmt->fetchAll();
$mechanics = distinct_mechanics();
$statuses = order_statuses();
$maxMileage = 9999999;

// Values for a new order, optionally pre-filled from ?customer_id= or ?vehicle_id=.
$preselectVehicleId = request_id('vehicle_id');
$preselectCustomerId = request_id('customer_id');
$prefilledVehicle = null;

if (!$isEdit) {
    if ($preselectVehicleId > 0) {
        $prefilledVehicle = get_vehicle($preselectVehicleId);
        if ($prefilledVehicle) {
            $preselectCustomerId = (int) $prefilledVehicle['customer_id'];
        }
    } elseif ($preselectCustomerId > 0) {
        $preselectVehicleId = (int) (fetch_one(
            'SELECT id FROM vehicles WHERE customer_id = ? AND garage_id = ? ORDER BY id DESC LIMIT 1',
            [$preselectCustomerId, $garageId]
        )['id'] ?? 0);
    }
}

$customerIds = array_map(static fn (array $c): int => (int) $c['id'], $customers);
$vehicleIds = array_map(static fn (array $v): int => (int) $v['id'], $vehicles);
if (!in_array($preselectCustomerId, $customerIds, true)) {
    $preselectCustomerId = 0;
}
if (!in_array($preselectVehicleId, $vehicleIds, true)) {
    $preselectVehicleId = 0;
}

$defaultTaxRate = (float) setting('tax_rate', '7');
$values = [
    'customer_id' => $isEdit ? (int) $order['customer_id'] : $preselectCustomerId,
    'vehicle_id' => $isEdit ? (int) $order['vehicle_id'] : $preselectVehicleId,
    'service_date' => $isEdit ? (string) $order['service_date'] : date('Y-m-d'),
    'mileage_in' => $isEdit ? (string) ($order['mileage_in'] ?? '') : (string) ($prefilledVehicle['mileage'] ?? ''),
    'complaint' => $isEdit ? (string) ($order['complaint'] ?? '') : '',
    'diagnosis' => $isEdit ? (string) ($order['diagnosis'] ?? '') : '',
    'mechanic' => $isEdit ? (string) $order['mechanic'] : '',
    'status' => $isEdit ? (string) $order['status'] : 'pending',
    'discount' => $isEdit ? (string) $order['discount'] : '0',
    'tax_rate' => $isEdit ? (string) $order['tax_rate'] : (string) $defaultTaxRate,
    'notes' => $isEdit ? (string) ($order['notes'] ?? '') : '',
];

$itemsForDisplay = [];
foreach ($existingItems as $existingItem) {
    $itemsForDisplay[] = [
        'item_type' => (string) $existingItem['item_type'],
        'description' => (string) $existingItem['description'],
        'quantity' => (string) $existingItem['quantity'],
        'unit_price' => (string) $existingItem['unit_price'],
    ];
}
if (!$itemsForDisplay) {
    $itemsForDisplay[] = ['item_type' => 'labor', 'description' => '', 'quantity' => '1', 'unit_price' => ''];
}

$errors = [];
$itemErrors = [];
$itemRowsToSave = [];
$savedOrderNo = '';

/**
 * Read one posted scalar value from an item array.
 */
$postedItemValue = static function ($source, int $index): string {
    if (!is_array($source) || !array_key_exists($index, $source)) {
        return '';
    }
    return is_string($source[$index]) ? trim($source[$index]) : '';
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $values = [
        'customer_id' => (int) post_str('customer_id'),
        'vehicle_id' => (int) post_str('vehicle_id'),
        'service_date' => post_str('service_date'),
        'mileage_in' => post_str('mileage_in'),
        'complaint' => clean_text(post_str('complaint'), 5000),
        'diagnosis' => clean_text(post_str('diagnosis'), 5000),
        'mechanic' => clean_text(post_str('mechanic'), 100),
        'status' => post_str('status'),
        'discount' => post_str('discount'),
        'tax_rate' => post_str('tax_rate'),
        'notes' => clean_text(post_str('notes'), 5000),
    ];

    $postedTypes = $_POST['item_type'] ?? [];
    $postedDescriptions = $_POST['item_description'] ?? [];
    $postedQuantities = $_POST['item_qty'] ?? [];
    $postedPrices = $_POST['item_unit_price'] ?? [];

    $itemsForDisplay = [];
    $postedCount = is_array($postedDescriptions) ? count($postedDescriptions) : 0;
    $lineNumber = 0;

    for ($i = 0; $i < $postedCount; $i++) {
        $type = $postedItemValue($postedTypes, $i) ?: 'labor';
        $description = clean_text($postedItemValue($postedDescriptions, $i), 255);
        $quantityRaw = $postedItemValue($postedQuantities, $i);
        $priceRaw = $postedItemValue($postedPrices, $i);

        $itemsForDisplay[] = [
            'item_type' => $type,
            'description' => $description,
            'quantity' => $quantityRaw,
            'unit_price' => $priceRaw,
        ];

        // Skip a completely untouched blank row (including the default template row).
        if ($description === '' && $priceRaw === '' && in_array($quantityRaw, ['', '1', '1.00'], true)) {
            continue;
        }

        $lineNumber++;
        $rowOk = true;

        if (!in_array($type, ['labor', 'part'], true)) {
            $itemErrors[] = 'Item ' . $lineNumber . ': choose Labour or Part.';
            $rowOk = false;
        }
        if ($description === '') {
            $itemErrors[] = 'Item ' . $lineNumber . ': enter a description.';
            $rowOk = false;
        }

        $quantity = parse_number($quantityRaw);
        if ($quantity === null || $quantity <= 0 || $quantity > 999999) {
            $itemErrors[] = 'Item ' . $lineNumber . ': quantity must be greater than 0.';
            $rowOk = false;
        }

        $unitPrice = parse_number($priceRaw);
        if ($unitPrice === null || $unitPrice < 0 || $unitPrice > 999999999) {
            $itemErrors[] = 'Item ' . $lineNumber . ': enter a valid unit price (0 or more).';
            $rowOk = false;
        }

        if ($rowOk) {
            $itemRowsToSave[] = [
                'item_type' => $type,
                'description' => $description,
                'quantity' => round((float) $quantity, 2),
                'unit_price' => round((float) $unitPrice, 2),
            ];
        }
    }

    if ($values['customer_id'] <= 0 || !in_array($values['customer_id'], $customerIds, true)) {
        $errors['customer_id'] = 'Select the customer for this repair order.';
    }
    if ($values['vehicle_id'] <= 0 || !in_array($values['vehicle_id'], $vehicleIds, true)) {
        $errors['vehicle_id'] = 'Select the vehicle for this repair order.';
    } elseif (isset($errors['customer_id']) === false) {
        $selectedVehicle = fetch_one('SELECT customer_id FROM vehicles WHERE id = ? AND garage_id = ?', [$values['vehicle_id'], $garageId]);
        if (!$selectedVehicle || (int) $selectedVehicle['customer_id'] !== (int) $values['customer_id']) {
            $errors['vehicle_id'] = 'The selected vehicle does not belong to the selected customer.';
        }
    }

    if ($values['service_date'] === '' || !valid_date($values['service_date'])) {
        $errors['service_date'] = 'Choose a valid service date.';
    }
    if (!array_key_exists($values['status'], $statuses)) {
        $errors['status'] = 'Choose a valid job status.';
    }

    $mileageIn = null;
    if ($values['mileage_in'] !== '') {
        $mileageIn = parse_int($values['mileage_in']);
        if ($mileageIn === null || $mileageIn < 0 || $mileageIn > $maxMileage) {
            $errors['mileage_in'] = 'Enter the mileage in kilometres (whole numbers only).';
        }
    }

    $discount = parse_number($values['discount']);
    if ($discount === null) {
        $discount = 0.0;
    }
    if ($discount < 0 || $discount > 999999999) {
        $errors['discount'] = 'Discount must be 0 or more.';
    }

    $taxRate = parse_number($values['tax_rate']);
    if ($taxRate === null) {
        $taxRate = 0.0;
    }
    if ($taxRate < 0 || $taxRate > 100) {
        $errors['tax_rate'] = 'VAT rate must be between 0 and 100.';
    }

    if (!$itemErrors && !isset($errors['discount'])) {
        $subtotal = 0.0;
        foreach ($itemRowsToSave as $itemRow) {
            $subtotal += $itemRow['quantity'] * $itemRow['unit_price'];
        }
        if ($discount > $subtotal) {
            $errors['discount'] = 'Discount cannot be greater than the subtotal.';
        } elseif ($isEdit && !isset($errors['tax_rate'])) {
            $paidRow = fetch_one(
                'SELECT COALESCE(SUM(p.amount), 0) AS paid FROM payments p JOIN orders o ON o.id = p.order_id WHERE p.order_id = ? AND o.garage_id = ?',
                [$id, $garageId]
            );
            $paidSoFar = (float) ($paidRow['paid'] ?? 0);
            $newTotals = calculate_totals($subtotal, $discount, $taxRate, $paidSoFar);
            if ($newTotals['total'] + 0.004 < $paidSoFar) {
                $errors['payments'] = 'The new total of ' . money($newTotals['total']) . ' is less than the payments already recorded ('
                    . money($paidSoFar) . '). Remove or adjust a payment first, or keep the total at least ' . money($paidSoFar) . '.';
            }
        }
    }

    if ($itemErrors) {
        flash('error', 'Please fix the line item errors and try again.');
    } elseif ($errors) {
        if (isset($errors['payments']) && count($errors) === 1) {
            flash('error', $errors['payments']);
        } else {
            flash('error', 'Please check the highlighted fields and try again.');
        }
    }

    if (!$errors && !$itemErrors) {
        $pdo = db();
        $pdo->beginTransaction();

        try {
            if ($isEdit) {
                $stmt = $pdo->prepare(
                    'UPDATE orders
                     SET customer_id = ?, vehicle_id = ?, service_date = ?, mileage_in = ?, complaint = ?, diagnosis = ?,
                         mechanic = ?, status = ?, discount = ?, tax_rate = ?, notes = ?
                     WHERE id = ? AND garage_id = ?'
                );
                $stmt->execute([
                    $values['customer_id'],
                    $values['vehicle_id'],
                    $values['service_date'],
                    $mileageIn,
                    $values['complaint'] !== '' ? $values['complaint'] : null,
                    $values['diagnosis'] !== '' ? $values['diagnosis'] : null,
                    $values['mechanic'],
                    $values['status'],
                    round($discount, 2),
                    round($taxRate, 2),
                    $values['notes'] !== '' ? $values['notes'] : null,
                    $id,
                    $garageId,
                ]);
                $savedOrderNo = (string) $order['order_no'];

                $stmt = $pdo->prepare('DELETE FROM order_items WHERE order_id = ?');
                $stmt->execute([$id]);
            } else {
                $savedOrderNo = generate_order_no($values['service_date']);
                $stmt = $pdo->prepare(
                    'INSERT INTO orders (garage_id, order_no, customer_id, vehicle_id, service_date, mileage_in, complaint, diagnosis,
                                         mechanic, status, discount, tax_rate, notes)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([
                    $garageId,
                    $savedOrderNo,
                    $values['customer_id'],
                    $values['vehicle_id'],
                    $values['service_date'],
                    $mileageIn,
                    $values['complaint'] !== '' ? $values['complaint'] : null,
                    $values['diagnosis'] !== '' ? $values['diagnosis'] : null,
                    $values['mechanic'],
                    $values['status'],
                    round($discount, 2),
                    round($taxRate, 2),
                    $values['notes'] !== '' ? $values['notes'] : null,
                ]);
                $id = (int) $pdo->lastInsertId();
            }

            $itemStmt = $pdo->prepare(
                'INSERT INTO order_items (order_id, item_type, description, quantity, unit_price, sort_order)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            foreach ($itemRowsToSave as $position => $itemRow) {
                $itemStmt->execute([
                    $id,
                    $itemRow['item_type'],
                    $itemRow['description'],
                    $itemRow['quantity'],
                    $itemRow['unit_price'],
                    $position,
                ]);
            }

            $pdo->commit();
            flash('success', $isEdit ? 'Repair order updated.' : 'Repair order ' . $savedOrderNo . ' created.');
            redirect('/order_view.php?id=' . $id);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}

if (!$itemsForDisplay) {
    $itemsForDisplay[] = ['item_type' => 'labor', 'description' => '', 'quantity' => '1', 'unit_price' => ''];
}

$canCreate = $isEdit || ($customers && $vehicles);
$cancelUrl = $isEdit ? '/order_view.php?id=' . $id : '/orders.php';

$initialLabor = 0.0;
$initialParts = 0.0;
foreach ($itemsForDisplay as $displayItem) {
    $qty = parse_number((string) $displayItem['quantity']) ?? 0.0;
    $price = parse_number((string) $displayItem['unit_price']) ?? 0.0;
    if ($qty <= 0 || $price < 0) {
        continue;
    }
    if ($displayItem['item_type'] === 'part') {
        $initialParts += $qty * $price;
    } else {
        $initialLabor += $qty * $price;
    }
}
$initialSubtotal = round($initialLabor + $initialParts, 2);
$discountInput = parse_number((string) $values['discount']) ?? 0.0;
$taxInput = parse_number((string) $values['tax_rate']) ?? 0.0;
$initialTotals = calculate_totals($initialSubtotal, max(0.0, $discountInput), min(100.0, max(0.0, $taxInput)));

$renderItemRow = static function (array $item): void {
    $type = in_array($item['item_type'], ['labor', 'part'], true) ? $item['item_type'] : 'labor';
    $quantity = (float) ($item['quantity'] !== '' ? $item['quantity'] : 1);
    $price = (float) ($item['unit_price'] !== '' ? $item['unit_price'] : 0);
    $lineTotal = $quantity * $price;
    ?>
    <div class="item-row" data-item-row>
        <select name="item_type[]" class="item-type" aria-label="Item type">
            <option value="labor"<?= $type === 'labor' ? ' selected' : '' ?>>Labour</option>
            <option value="part"<?= $type === 'part' ? ' selected' : '' ?>>Part</option>
        </select>
        <input type="text" name="item_description[]" class="item-desc" value="<?= e((string) $item['description']) ?>" maxlength="255" placeholder="Description of work or part" aria-label="Description">
        <input type="number" name="item_qty[]" class="item-qty" value="<?= e(format_qty($quantity)) ?>" min="0.01" step="0.01" placeholder="1" aria-label="Quantity">
        <input type="number" name="item_unit_price[]" class="item-price" value="<?= $item['unit_price'] !== '' ? e(money_input($price)) : '' ?>" min="0" step="0.01" placeholder="0.00" aria-label="Unit price">
        <span class="item-total" data-line-total><?= e(money($lineTotal)) ?></span>
        <button class="remove-item" type="button" data-remove-item aria-label="Remove item" title="Remove item"><?= icon('trash', 16) ?></button>
    </div>
    <?php
};

render_header($isEdit ? 'Edit repair order' : 'New repair order', 'orders');
?>
<a class="back-link" href="<?= e($isEdit ? '/order_view.php?id=' . $id : '/orders.php') ?>"><?= icon('arrow-left', 15) ?> Back to <?= $isEdit ? 'repair order' : 'repair orders' ?></a>
<?php page_heading(
    $isEdit ? 'Edit repair order ' . data_marker($order['order_no']) : 'New repair order',
    $isEdit ? 'Update the job details, parts, labour and charges.' : 'Record the customer, vehicle, mechanic and all parts and labour for this job. The bill can be printed in A4 or B4.'
); ?>

<?php if (!$canCreate): ?>
    <div class="card">
        <div class="empty-state empty-state-lg">
            <span class="empty-icon"><?= icon('wrench', 28) ?></span>
            <h2><?= !$customers ? 'Add a customer first' : 'Add a vehicle first' ?></h2>
            <p><?= !$customers ? 'A repair order needs a customer. Create the customer profile, add their vehicle, then return to open the job.' : 'The customer needs at least one vehicle before a repair order can be created.' ?></p>
            <div class="empty-actions">
                <?php if (!$customers): ?>
                    <a class="btn btn-primary" href="/customer_form.php"><?= icon('plus', 17) ?> Add customer</a>
                <?php else: ?>
                    <a class="btn btn-primary" href="/customer_form.php"><?= icon('users', 17) ?> Add customer</a>
                    <a class="btn btn-secondary" href="/vehicle_form.php"><?= icon('car', 17) ?> Add vehicle</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php else: ?>
    <form id="order-form" class="order-form-grid" method="post" action="/order_form.php<?= $isEdit ? '?id=' . $id : '' ?>"
          data-currency="<?= e(currency_symbol()) ?>"
          data-i18n="<?= e(js_translation_data([
              'Select a customer first…',
              'No vehicles for this customer',
              'Select a vehicle…',
              'Choose a customer to see their vehicles.',
              'This customer has no vehicles yet. ',
              'Add a vehicle',
              ' (opens in a new tab), then reload this page.',
              'vehicle',
              'vehicles',
              ' for this customer.',
          ])) ?>">
        <?= csrf_field() ?>
        <div class="order-main">
            <div class="card form-card">
                <div class="form-section">
                    <div class="form-section-title"><?= icon('file', 15) ?> Job details</div>
                    <div class="form-grid">
                        <div class="form-field">
                            <label for="customer_id">Customer <span class="required">*</span></label>
                            <select id="customer_id" name="customer_id" required<?= isset($errors['customer_id']) ? ' class="is-invalid"' : '' ?>>
                                <option value="">Select a customer…</option>
                                <?php foreach ($customers as $customer): ?>
                                    <option value="<?= (int) $customer['id'] ?>"<?= (int) $values['customer_id'] === (int) $customer['id'] ? ' selected' : '' ?>>
                                        <?= data_text($customer['name']) ?> — <?= e($customer['phone']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (isset($errors['customer_id'])): ?><div class="field-error"><?= e($errors['customer_id']) ?></div><?php endif; ?>
                        </div>
                        <div class="form-field">
                            <label for="vehicle_id">Vehicle <span class="required">*</span></label>
                            <select id="vehicle_id" name="vehicle_id" required<?= isset($errors['vehicle_id']) ? ' class="is-invalid"' : '' ?>>
                                <option value="">Select a customer first…</option>
                                <?php foreach ($vehicles as $vehicle): ?>
                                    <option value="<?= (int) $vehicle['id'] ?>" data-customer="<?= (int) $vehicle['customer_id'] ?>"<?= (int) $values['vehicle_id'] === (int) $vehicle['id'] ? ' selected' : '' ?>>
                                        <?= e(vehicle_label($vehicle)) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (isset($errors['vehicle_id'])): ?><div class="field-error"><?= e($errors['vehicle_id']) ?></div><?php endif; ?>
                            <div class="form-hint" id="vehicle-hint">The vehicle list follows the selected customer.</div>
                        </div>

                        <div class="form-field">
                            <label for="service_date">Service date <span class="required">*</span></label>
                            <input id="service_date" name="service_date" type="date" value="<?= e($values['service_date']) ?>" required<?= isset($errors['service_date']) ? ' class="is-invalid"' : '' ?>>
                            <?php if (isset($errors['service_date'])): ?><div class="field-error"><?= e($errors['service_date']) ?></div><?php endif; ?>
                        </div>
                        <div class="form-field">
                            <label for="status">Job status</label>
                            <select id="status" name="status">
                                <?php foreach ($statuses as $statusKey => $statusName): ?>
                                    <option value="<?= e($statusKey) ?>"<?= $values['status'] === $statusKey ? ' selected' : '' ?>><?= e($statusName) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (isset($errors['status'])): ?><div class="field-error"><?= e($errors['status']) ?></div><?php endif; ?>
                        </div>

                        <div class="form-field">
                            <label for="mileage_in">Mileage in (km) <span class="optional">optional</span></label>
                            <input id="mileage_in" name="mileage_in" type="number" value="<?= e((string) $values['mileage_in']) ?>" min="0" max="<?= $maxMileage ?>" step="1" placeholder="e.g. 85000"<?= isset($errors['mileage_in']) ? ' class="is-invalid"' : '' ?>>
                            <?php if (isset($errors['mileage_in'])): ?><div class="field-error"><?= e($errors['mileage_in']) ?></div><?php endif; ?>
                        </div>
                        <div class="form-field">
                            <label for="mechanic">Mechanic <span class="optional">optional</span></label>
                            <input id="mechanic" name="mechanic" type="text" value="<?= e($values['mechanic']) ?>" maxlength="100" list="mechanic-list" placeholder="Assigned mechanic">
                            <datalist id="mechanic-list">
                                <?php foreach ($mechanics as $mechanicName): ?><option value="<?= e($mechanicName) ?>"><?php endforeach; ?>
                            </datalist>
                        </div>

                        <div class="form-field full">
                            <label for="complaint">Customer complaint / requested work</label>
                            <textarea id="complaint" name="complaint" rows="3" maxlength="5000" placeholder="What did the customer report? e.g. Engine warning light on, brake noise…"><?= e($values['complaint']) ?></textarea>
                        </div>
                        <div class="form-field full">
                            <label for="diagnosis">Diagnosis / work performed</label>
                            <textarea id="diagnosis" name="diagnosis" rows="3" maxlength="5000" placeholder="What did the mechanic find and fix?"><?= e($values['diagnosis']) ?></textarea>
                        </div>
                        <div class="form-field full">
                            <label for="notes">Internal notes <span class="optional">optional</span></label>
                            <textarea id="notes" name="notes" rows="2" maxlength="5000" placeholder="Notes for the workshop team (not normally shown on the customer bill)…"><?= e($values['notes']) ?></textarea>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card form-card">
                <div class="form-section">
                    <div class="form-section-title"><?= icon('receipt', 15) ?> Parts &amp; labour</div>

                    <?php if ($itemErrors): ?>
                        <div class="flash flash-error" role="alert" style="margin-bottom: 14px;">
                            <span class="flash-icon"><?= icon('alert', 18) ?></span>
                            <span class="flash-text">
                                <?php foreach ($itemErrors as $itemError): ?><span style="display: block;"><?= e($itemError) ?></span><?php endforeach; ?>
                            </span>
                        </div>
                    <?php endif; ?>

                    <div class="items-editor" id="items-editor">
                        <div class="items-header">
                            <span>Type</span>
                            <span>Description</span>
                            <span class="num">Qty</span>
                            <span class="num">Unit price</span>
                            <span class="num">Line total</span>
                            <span></span>
                        </div>
                        <div id="item-rows">
                            <?php foreach ($itemsForDisplay as $displayItem): ?>
                                <?php $renderItemRow($displayItem); ?>
                            <?php endforeach; ?>
                        </div>
                        <button class="btn btn-secondary btn-sm items-add" id="add-item" type="button"><?= icon('plus', 15) ?> Add line item</button>
                        <div class="form-hint">Add each part and labour operation as its own line. Quantities can be decimal (for example 4.5 litres of oil). The bill lists each line and calculates the total.</div>
                    </div>
                </div>
            </div>
        </div>

        <aside class="order-form-side">
            <div class="card form-total-box">
                <h3>Charges &amp; VAT</h3>
                <div class="form-field">
                    <label for="discount">Discount (<?= e(currency_symbol()) ?>)</label>
                    <input id="discount" name="discount" type="number" value="<?= e($values['discount'] !== '' ? (string) (float) $values['discount'] : '0') ?>" min="0" step="0.01"<?= isset($errors['discount']) ? ' class="is-invalid"' : '' ?>>
                    <?php if (isset($errors['discount'])): ?><div class="field-error"><?= e($errors['discount']) ?></div><?php endif; ?>
                </div>
                <div class="form-field" style="margin-top: 10px;">
                    <label for="tax_rate">VAT rate (%)</label>
                    <input id="tax_rate" name="tax_rate" type="number" value="<?= e($values['tax_rate']) ?>" min="0" max="100" step="0.01"<?= isset($errors['tax_rate']) ? ' class="is-invalid"' : '' ?>>
                    <?php if (isset($errors['tax_rate'])): ?><div class="field-error"><?= e($errors['tax_rate']) ?></div><?php endif; ?>
                    <div class="form-hint">Set to 0 if this business is not VAT registered.</div>
                </div>

                <div class="totals-divider" style="margin-top: 16px;"></div>
                <div class="totals-row"><span>Labour</span><strong id="sum-labor"><?= money($initialLabor) ?></strong></div>
                <div class="totals-row"><span>Parts</span><strong id="sum-parts"><?= money($initialParts) ?></strong></div>
                <div class="totals-row"><span>Subtotal</span><strong id="sum-subtotal"><?= money($initialTotals['subtotal']) ?></strong></div>
                <div class="totals-row discount"><span>Discount</span><strong id="sum-discount">-<?= money($initialTotals['discount']) ?></strong></div>
                <div class="totals-row"><span>VAT <span id="sum-tax-label">(<?= e(format_qty($initialTotals['tax_rate'])) ?>%)</span></span><strong id="sum-tax"><?= money($initialTotals['tax']) ?></strong></div>
                <div class="totals-divider"></div>
                <div class="totals-row grand"><span>Total</span><strong id="sum-total"><?= money($initialTotals['total']) ?></strong></div>
                <?php if (isset($errors['payments'])): ?><div class="field-error" style="margin-top: 8px;"><?= e($errors['payments']) ?></div><?php endif; ?>

                <div class="form-actions" style="margin-top: 18px;">
                    <button class="btn btn-primary btn-block" type="submit"><?= icon('check', 17) ?> <?= $isEdit ? 'Save changes' : 'Create repair order' ?></button>
                    <a class="btn btn-secondary btn-block" href="<?= e($cancelUrl) ?>">Cancel</a>
                </div>
            </div>
            <div class="card card-body">
                <p class="small muted">The invoice will use the business details from <a href="/settings.php">Settings</a>. Record payments after saving the repair order.</p>
            </div>
        </aside>
    </form>

    <template id="item-row-template">
        <?php $renderItemRow(['item_type' => 'labor', 'description' => '', 'quantity' => '1', 'unit_price' => '']); ?>
    </template>
<?php endif; ?>

<?php if ($canCreate): ?><script src="/assets/order-form.js?v=<?= e(app_version()) ?>"></script><?php endif; ?>
<?php
render_footer();
?>
