<?php
declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';
require_tenant_user();
require_permission('manage_operations');

$garageId = tenant_garage_id();
$id = request_id();
$isEdit = $id > 0;
$vehicle = null;

if ($isEdit) {
    $vehicle = get_vehicle($id);
    if (!$vehicle) {
        abort_not_found('Vehicle not found', 'This vehicle record no longer exists.');
    }
}

$stmt = db()->prepare('SELECT id, name, phone FROM customers WHERE garage_id = ? ORDER BY name ASC, id ASC');
$stmt->execute([$garageId]);
$customers = $stmt->fetchAll();

$preselectedCustomer = request_id('customer_id');
if (!$isEdit && $preselectedCustomer <= 0) {
    $preselectedCustomer = $vehicle ? (int) $vehicle['customer_id'] : 0;
}

$values = [
    'customer_id' => (int) ($vehicle['customer_id'] ?? $preselectedCustomer),
    'plate_no' => $vehicle['plate_no'] ?? '',
    'plate_province' => $vehicle['plate_province'] ?? '',
    'make' => $vehicle['make'] ?? '',
    'model' => $vehicle['model'] ?? '',
    'year' => $vehicle['year'] ?? '',
    'color' => $vehicle['color'] ?? '',
    'vin' => $vehicle['vin'] ?? '',
    'mileage' => $vehicle['mileage'] ?? '',
    'notes' => $vehicle['notes'] ?? '',
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $values = [
        'customer_id' => (int) post_str('customer_id'),
        'plate_no' => preg_replace('/\s+/u', ' ', clean_text(post_str('plate_no'), 30)) ?? '',
        'plate_province' => preg_replace('/\s+/u', ' ', clean_text(post_str('plate_province'), 60)) ?? '',
        'make' => clean_text(post_str('make'), 80),
        'model' => clean_text(post_str('model'), 80),
        'year' => clean_text(post_str('year'), 4),
        'color' => clean_text(post_str('color'), 50),
        'vin' => mb_strtoupper(clean_text(post_str('vin'), 40)),
        'mileage' => clean_text(post_str('mileage'), 10),
        'notes' => clean_text(post_str('notes'), 2000),
    ];

    $customerIds = array_map(static fn (array $c): int => (int) $c['id'], $customers);
    if ($values['customer_id'] <= 0 || !in_array($values['customer_id'], $customerIds, true)) {
        $errors['customer_id'] = 'Choose the customer who owns this vehicle.';
    }
    if ($values['plate_no'] === '') {
        $errors['plate_no'] = 'Enter the car plate number.';
    }

    $year = null;
    if ($values['year'] !== '') {
        $year = parse_int($values['year']);
        $maxYear = (int) date('Y') + 1;
        if ($year === null || $year < 1900 || $year > $maxYear) {
            $errors['year'] = 'Enter a year between 1900 and ' . $maxYear . '.';
        }
    }

    $mileage = null;
    if ($values['mileage'] !== '') {
        $mileage = parse_int($values['mileage']);
        if ($mileage === null || $mileage < 0 || $mileage > 9999999) {
            $errors['mileage'] = 'Enter the mileage in kilometres (whole numbers only).';
        }
    }

    if (!$errors) {
        if ($isEdit) {
            $stmt = db()->prepare(
                'UPDATE vehicles
                 SET customer_id = ?, plate_no = ?, plate_province = ?, make = ?, model = ?, year = ?, color = ?, vin = ?, mileage = ?, notes = ?
                 WHERE id = ? AND garage_id = ?'
            );
            $stmt->execute([
                $values['customer_id'],
                $values['plate_no'],
                $values['plate_province'],
                $values['make'],
                $values['model'],
                $year,
                $values['color'],
                $values['vin'],
                $mileage,
                $values['notes'] !== '' ? $values['notes'] : null,
                $id,
                $garageId,
            ]);
            flash('success', 'Vehicle details updated.');
        } else {
            $stmt = db()->prepare(
                'INSERT INTO vehicles (garage_id, customer_id, plate_no, plate_province, make, model, year, color, vin, mileage, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $garageId,
                $values['customer_id'],
                $values['plate_no'],
                $values['plate_province'],
                $values['make'],
                $values['model'],
                $year,
                $values['color'],
                $values['vin'],
                $mileage,
                $values['notes'] !== '' ? $values['notes'] : null,
            ]);
            $id = (int) db()->lastInsertId();
            flash('success', 'Vehicle added. You can now create a repair order for it.');
        }
        redirect('/vehicle_view.php?id=' . $id);
    }

    flash('error', 'Please check the highlighted fields and try again.');
}

$cancelUrl = $isEdit
    ? '/vehicle_view.php?id=' . $id
    : ($values['customer_id'] > 0 ? '/customer_view.php?id=' . (int) $values['customer_id'] : '/vehicles.php');

render_header($isEdit ? 'Edit vehicle' : 'New vehicle', 'vehicles');
?>
<div class="actions-row mb-2">
    <a class="back-link" href="<?= e($cancelUrl) ?>"><?= icon('arrow-left', 15) ?> Back to <?= $isEdit ? 'vehicle' : 'vehicles' ?></a>
</div>
<?php page_heading($isEdit ? 'Edit vehicle' : 'Add a vehicle', $isEdit ? 'Update the plate, vehicle details or owner.' : 'Register a car to a customer. The car plate number can be searched from any page.'); ?>

<?php if (!$customers): ?>
    <div class="card">
        <div class="empty-state empty-state-lg">
            <span class="empty-icon"><?= icon('users', 28) ?></span>
            <h2>Add a customer first</h2>
            <p>A vehicle always belongs to a customer. Create the customer record, then come back to add their car.</p>
            <div class="empty-actions">
                <a class="btn btn-primary" href="/customer_form.php"><?= icon('plus', 17) ?> Add customer</a>
                <a class="btn btn-secondary" href="/customers.php">View customers</a>
            </div>
        </div>
    </div>
<?php else: ?>
    <div class="card form-card" style="max-width: 940px;">
        <form method="post" action="/vehicle_form.php<?= $isEdit ? '?id=' . $id : '' ?>">
            <?= csrf_field() ?>
            <div class="form-section">
                <div class="form-section-title"><?= icon('users', 15) ?> Owner</div>
                <div class="form-grid">
                    <div class="form-field full">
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
                        <div class="form-hint">Not on the list? <a href="/customer_form.php">Add a new customer</a>, then return here.</div>
                    </div>
                </div>
            </div>

            <div class="form-section">
                <div class="form-section-title"><?= icon('car', 15) ?> Vehicle details</div>
                <div class="form-grid">
                    <div class="form-field">
                        <label for="plate_no">Car plate number <span class="required">*</span></label>
                        <input id="plate_no" name="plate_no" type="text" value="<?= e($values['plate_no']) ?>" maxlength="30" required placeholder="e.g. 1กก 1234"<?= isset($errors['plate_no']) ? ' class="is-invalid"' : '' ?>>
                        <?php if (isset($errors['plate_no'])): ?><div class="field-error"><?= e($errors['plate_no']) ?></div><?php endif; ?>
                        <div class="form-hint">Enter the plate exactly as it appears on the car.</div>
                    </div>
                    <div class="form-field">
                        <label for="plate_province">Province <span class="optional">optional</span></label>
                        <input id="plate_province" name="plate_province" type="text" value="<?= e($values['plate_province']) ?>" maxlength="60" placeholder="e.g. Bangkok">
                    </div>
                    <div class="form-field">
                        <label for="make">Make <span class="optional">optional</span></label>
                        <input id="make" name="make" type="text" value="<?= e($values['make']) ?>" maxlength="80" placeholder="e.g. Toyota">
                    </div>
                    <div class="form-field">
                        <label for="model">Model <span class="optional">optional</span></label>
                        <input id="model" name="model" type="text" value="<?= e($values['model']) ?>" maxlength="80" placeholder="e.g. Corolla Altis">
                    </div>
                    <div class="form-field">
                        <label for="year">Year <span class="optional">optional</span></label>
                        <input id="year" name="year" type="number" value="<?= e((string) $values['year']) ?>" min="1900" max="<?= (int) date('Y') + 1 ?>" step="1" placeholder="e.g. 2020"<?= isset($errors['year']) ? ' class="is-invalid"' : '' ?>>
                        <?php if (isset($errors['year'])): ?><div class="field-error"><?= e($errors['year']) ?></div><?php endif; ?>
                    </div>
                    <div class="form-field">
                        <label for="color">Colour <span class="optional">optional</span></label>
                        <input id="color" name="color" type="text" value="<?= e($values['color']) ?>" maxlength="50" placeholder="e.g. Silver">
                    </div>
                    <div class="form-field">
                        <label for="vin">VIN / chassis number <span class="optional">optional</span></label>
                        <input id="vin" name="vin" type="text" value="<?= e($values['vin']) ?>" maxlength="40" placeholder="Vehicle identification number">
                        <div class="form-hint">Searchable from the vehicle search.</div>
                    </div>
                    <div class="form-field">
                        <label for="mileage">Current mileage (km) <span class="optional">optional</span></label>
                        <input id="mileage" name="mileage" type="number" value="<?= e((string) $values['mileage']) ?>" min="0" max="9999999" step="1" placeholder="e.g. 85000"<?= isset($errors['mileage']) ? ' class="is-invalid"' : '' ?>>
                        <?php if (isset($errors['mileage'])): ?><div class="field-error"><?= e($errors['mileage']) ?></div><?php endif; ?>
                    </div>
                    <div class="form-field full">
                        <label for="notes">Vehicle notes <span class="optional">optional</span></label>
                        <textarea id="notes" name="notes" rows="3" maxlength="2000" placeholder="Service reminders, known faults, modifications…"><?= e((string) $values['notes']) ?></textarea>
                    </div>
                </div>
            </div>

            <div class="form-actions">
                <button class="btn btn-primary" type="submit"><?= icon('check', 17) ?> <?= $isEdit ? 'Save changes' : 'Add vehicle' ?></button>
                <a class="btn btn-secondary" href="<?= e($cancelUrl) ?>">Cancel</a>
            </div>
        </form>
    </div>
<?php endif; ?>

<?php
render_footer();
