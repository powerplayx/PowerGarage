<?php
declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';
require_tenant_user();
require_permission('manage_operations');

$garageId = tenant_garage_id();
$id = request_id();
$isEdit = $id > 0;
$customer = null;

if ($isEdit) {
    $customer = get_customer($id);
    if (!$customer) {
        abort_not_found('Customer not found', 'This customer record no longer exists.');
    }
}

$values = [
    'name' => $customer['name'] ?? '',
    'phone' => $customer['phone'] ?? '',
    'email' => $customer['email'] ?? '',
    'address' => $customer['address'] ?? '',
    'notes' => $customer['notes'] ?? '',
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $values = [
        'name' => clean_text(post_str('name'), 150),
        'phone' => clean_text(post_str('phone'), 50),
        'email' => clean_text(post_str('email'), 150),
        'address' => clean_text(post_str('address'), 1000),
        'notes' => clean_text(post_str('notes'), 3000),
    ];

    if ($values['name'] === '') {
        $errors['name'] = 'Enter the customer’s name.';
    }
    if ($values['phone'] === '') {
        $errors['phone'] = 'Enter a mobile phone number so the customer can be found and contacted.';
    } elseif (!preg_match('/\d/', $values['phone'])) {
        $errors['phone'] = 'Enter a valid mobile phone number.';
    }
    if ($values['email'] !== '' && !filter_var($values['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Enter a valid email address, or leave this field empty.';
    }

    if (!$errors) {
        if ($isEdit) {
            $stmt = db()->prepare(
                'UPDATE customers SET name = ?, phone = ?, email = ?, address = ?, notes = ? WHERE id = ? AND garage_id = ?'
            );
            $stmt->execute([
                $values['name'],
                $values['phone'],
                $values['email'],
                $values['address'] !== '' ? $values['address'] : null,
                $values['notes'] !== '' ? $values['notes'] : null,
                $id,
                $garageId,
            ]);
            flash('success', 'Customer details updated.');
        } else {
            $stmt = db()->prepare(
                'INSERT INTO customers (garage_id, name, phone, email, address, notes) VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $garageId,
                $values['name'],
                $values['phone'],
                $values['email'],
                $values['address'] !== '' ? $values['address'] : null,
                $values['notes'] !== '' ? $values['notes'] : null,
            ]);
            $id = (int) db()->lastInsertId();
            flash('success', 'Customer added. You can now add a vehicle for them.');
        }
        redirect('/customer_view.php?id=' . $id);
    }

    flash('error', 'Please check the highlighted fields and try again.');
}

$cancelUrl = $isEdit ? '/customer_view.php?id=' . $id : '/customers.php';

render_header($isEdit ? 'Edit customer' : 'New customer', 'customers');
?>
<div class="actions-row mb-2">
    <a class="back-link" href="<?= e($cancelUrl) ?>"><?= icon('arrow-left', 15) ?> Back to <?= $isEdit ? 'customer' : 'customers' ?></a>
</div>
<?php page_heading($isEdit ? 'Edit customer' : 'New customer', $isEdit ? 'Update this customer’s contact details and notes.' : 'Add the customer before creating a vehicle or repair order. The mobile number is used for search.'); ?>

<div class="card form-card" style="max-width: 900px;">
    <form method="post" action="/customer_form.php<?= $isEdit ? '?id=' . $id : '' ?>">
        <?= csrf_field() ?>
        <div class="form-section">
            <div class="form-section-title"><?= icon('users', 15) ?> Customer details</div>
            <div class="form-grid">
                <div class="form-field">
                    <label for="name">Customer name <span class="required">*</span></label>
                    <input id="name" name="name" type="text" value="<?= data_text($values['name']) ?>" maxlength="150" required autocomplete="name" placeholder="e.g. Somchai Jaidee"<?= isset($errors['name']) ? ' class="is-invalid"' : '' ?>>
                    <?php if (isset($errors['name'])): ?><div class="field-error"><?= data_text($errors['name']) ?></div><?php endif; ?>
                </div>
                <div class="form-field">
                    <label for="phone">Mobile phone <span class="required">*</span></label>
                    <input id="phone" name="phone" type="tel" value="<?= e($values['phone']) ?>" maxlength="50" required autocomplete="tel" placeholder="e.g. 081 234 5678"<?= isset($errors['phone']) ? ' class="is-invalid"' : '' ?>>
                    <?php if (isset($errors['phone'])): ?><div class="field-error"><?= e($errors['phone']) ?></div><?php endif; ?>
                    <div class="form-hint">Used to search the customer and shown on repair orders.</div>
                </div>
                <div class="form-field">
                    <label for="email">Email <span class="optional">optional</span></label>
                    <input id="email" name="email" type="email" value="<?= e($values['email']) ?>" maxlength="150" autocomplete="email" placeholder="name@example.com"<?= isset($errors['email']) ? ' class="is-invalid"' : '' ?>>
                    <?php if (isset($errors['email'])): ?><div class="field-error"><?= e($errors['email']) ?></div><?php endif; ?>
                </div>
                <div class="form-field">
                    <label for="address">Address <span class="optional">optional</span></label>
                    <input id="address" name="address" type="text" value="<?= e((string) $values['address']) ?>" maxlength="1000" autocomplete="street-address" placeholder="House number, street, district, province">
                </div>
                <div class="form-field full">
                    <label for="notes">Notes <span class="optional">optional</span></label>
                    <textarea id="notes" name="notes" rows="4" maxlength="3000" placeholder="Preferred contact time, special requests, or other useful information…"><?= e((string) $values['notes']) ?></textarea>
                </div>
            </div>
        </div>

        <div class="form-actions">
            <button class="btn btn-primary" type="submit"><?= icon('check', 17) ?> <?= $isEdit ? 'Save changes' : 'Add customer' ?></button>
            <a class="btn btn-secondary" href="<?= e($cancelUrl) ?>">Cancel</a>
            <span class="spacer"></span>
            <?php if ($isEdit): ?>
                <a class="btn btn-ghost" href="/order_form.php?customer_id=<?= $id ?>"><?= icon('plus', 16) ?> New order for this customer</a>
            <?php endif; ?>
        </div>
    </form>
</div>
<?php
render_footer();
