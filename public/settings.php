<?php
declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';
require_tenant_user();
require_permission('manage_settings');

$keys = [
    'business_name',
    'business_address',
    'business_phone',
    'business_email',
    'tax_id',
    'invoice_prefix',
    'tax_rate',
    'currency_symbol',
    'invoice_footer',
    'default_paper',
];

$values = [];
foreach ($keys as $key) {
    $defaults = [
        'business_name' => 'PowerGarage',
        'invoice_prefix' => 'PG',
        'tax_rate' => '7',
        'currency_symbol' => '฿',
        'invoice_footer' => 'Thank you for choosing PowerGarage. Please keep this invoice for your records.',
        'default_paper' => 'A4',
    ];
    $values[$key] = setting($key, $defaults[$key] ?? '');
}
// The old B4 choice now maps to the 80mm thermal layout.
$values['default_paper'] = normalize_print_paper((string) $values['default_paper']) ?: 'A4';

$errors = [];
$action = $_SERVER['REQUEST_METHOD'] === 'POST' ? post_str('action', 'save') : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    if ($action === 'upload_logo') {
        $garageId = tenant_garage_id();
        $logoUpload = store_garage_logo_upload($_FILES['logo'] ?? [], $garageId);
        if (!$logoUpload['ok']) {
            flash('error', $logoUpload['error']);
            redirect('/settings.php');
        }

        $oldLogo = setting('business_logo', '', $garageId);
        try {
            $pdo = db();
            $pdo->beginTransaction();
            save_setting('business_logo', $logoUpload['file_path'], $garageId);
            $pdo->commit();
        } catch (Throwable $e) {
            if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            delete_garage_logo_file($logoUpload['file_path']);
            throw $e;
        }
        if ($oldLogo !== '') {
            delete_garage_logo_file($oldLogo);
        }
        flash('success', 'Garage logo updated.');
        redirect('/settings.php');
    }

    if ($action === 'remove_logo') {
        $garageId = tenant_garage_id();
        $oldLogo = setting('business_logo', '', $garageId);
        if ($oldLogo === '') {
            flash('info', 'No garage logo is currently set.');
            redirect('/settings.php');
        }
        save_setting('business_logo', '', $garageId);
        delete_garage_logo_file($oldLogo);
        flash('success', 'Garage logo removed.');
        redirect('/settings.php');
    }

    if ($action === 'upload_footer_image') {
        $garageId = tenant_garage_id();
        $footerUpload = store_garage_footer_image_upload($_FILES['footer_image'] ?? [], $garageId);
        if (!$footerUpload['ok']) {
            flash('error', $footerUpload['error']);
            redirect('/settings.php');
        }

        $oldFooterImage = setting('invoice_footer_image', '', $garageId);
        try {
            $pdo = db();
            $pdo->beginTransaction();
            save_setting('invoice_footer_image', $footerUpload['file_path'], $garageId);
            $pdo->commit();
        } catch (Throwable $e) {
            if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            delete_garage_footer_image_file($footerUpload['file_path']);
            throw $e;
        }
        if ($oldFooterImage !== '') {
            delete_garage_footer_image_file($oldFooterImage);
        }
        flash('success', 'Invoice footer image updated.');
        redirect('/settings.php');
    }

    if ($action === 'remove_footer_image') {
        $garageId = tenant_garage_id();
        $oldFooterImage = setting('invoice_footer_image', '', $garageId);
        if ($oldFooterImage === '') {
            flash('info', 'No invoice footer image is currently set.');
            redirect('/settings.php');
        }
        save_setting('invoice_footer_image', '', $garageId);
        delete_garage_footer_image_file($oldFooterImage);
        flash('success', 'Invoice footer image removed.');
        redirect('/settings.php');
    }

    foreach ($keys as $key) {
        $values[$key] = clean_text(post_str($key), $key === 'business_address' || $key === 'invoice_footer' ? 1500 : 150);
    }

    if ($values['business_name'] === '') {
        $errors['business_name'] = 'Enter the name shown on bills and invoices.';
    }
    if ($values['business_email'] !== '' && !filter_var($values['business_email'], FILTER_VALIDATE_EMAIL)) {
        $errors['business_email'] = 'Enter a valid email address, or leave it empty.';
    }
    $prefix = $values['invoice_prefix'] === '' ? 'PG' : $values['invoice_prefix'];
    if (!preg_match('/^[A-Za-z0-9_-]{1,12}$/', $prefix)) {
        $errors['invoice_prefix'] = 'Use 1–12 letters, numbers, hyphens or underscores.';
    }
    $taxRate = parse_number($values['tax_rate']);
    if ($taxRate === null || $taxRate < 0 || $taxRate > 100) {
        $errors['tax_rate'] = 'Enter a VAT rate between 0 and 100.';
    }
    if ($values['currency_symbol'] === '') {
        $errors['currency_symbol'] = 'Enter a currency symbol, for example ฿ or $.';
    }
    $normalizedPaper = normalize_print_paper((string) $values['default_paper']);
    if ($normalizedPaper === '') {
        $errors['default_paper'] = 'Choose A4, A5 or 80mm Thermal.';
    } else {
        $values['default_paper'] = $normalizedPaper;
    }

    if ($errors) {
        flash('error', 'Please check the highlighted settings and try again.');
    } else {
        $values['invoice_prefix'] = $prefix;
        try {
            $pdo = db();
            $pdo->beginTransaction();
            foreach ($keys as $key) {
                save_setting($key, (string) $values[$key]);
            }
            $pdo->commit();
            sync_garage_profile(tenant_garage_id());
            flash('success', 'Settings saved. New bills will use these details.');
            redirect('/settings.php');
        } catch (Throwable $e) {
            if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}

$logoUrl = garage_logo_url(tenant_garage_id());
$footerImageUrl = garage_footer_image_url(tenant_garage_id());

render_header('Settings', 'settings');
page_heading('Settings', 'Business details used on every customer bill, along with invoice numbering and VAT defaults.');
?>

<div class="card card-body logo-settings-card">
    <div class="logo-settings-layout">
        <div class="logo-preview">
            <?php if ($logoUrl !== ''): ?>
                <img src="<?= e($logoUrl) ?>" alt="Current garage logo">
            <?php else: ?>
                <span class="logo-preview-empty"><?= icon('building', 28) ?><span>No logo uploaded</span></span>
            <?php endif; ?>
        </div>
        <div class="logo-settings-main">
            <h3>Garage logo</h3>
            <p class="form-hint">Shown in the sidebar and at the top of customer bills. Use a square or landscape JPG, PNG or WebP image up to 2 MB and 5000 × 5000 pixels.</p>
            <div class="logo-settings-actions">
                <form class="logo-upload-form" method="post" action="/settings.php" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="upload_logo">
                    <div class="form-field">
                        <label for="logo_file">Logo file</label>
                        <input id="logo_file" name="logo" type="file" accept="image/jpeg,image/png,image/webp" required>
                    </div>
                    <button class="btn btn-primary btn-sm" type="submit"><?= icon('upload', 15) ?> Upload logo</button>
                </form>
                <?php if ($logoUrl !== ''): ?>
                    <form class="logo-remove-form" method="post" action="/settings.php" data-confirm="Remove this garage logo?">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="remove_logo">
                        <button class="btn btn-danger btn-sm" type="submit"><?= icon('trash', 15) ?> Remove logo</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="card card-body logo-settings-card">
    <div class="logo-settings-layout">
        <div class="logo-preview footer-image-preview">
            <?php if ($footerImageUrl !== ''): ?>
                <img src="<?= e($footerImageUrl) ?>" alt="Current invoice footer image">
            <?php else: ?>
                <span class="logo-preview-empty"><?= icon('receipt', 28) ?><span>No footer image uploaded</span></span>
            <?php endif; ?>
        </div>
        <div class="logo-settings-main">
            <h3>Invoice footer image</h3>
            <p class="form-hint">Shown at the bottom of customer bills, for example a payment QR code or a thank-you image. Use a JPG, PNG or WebP image up to 2 MB and 5000 × 5000 pixels.</p>
            <div class="logo-settings-actions">
                <form class="logo-upload-form" method="post" action="/settings.php" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="upload_footer_image">
                    <div class="form-field">
                        <label for="footer_image_file">Footer image file</label>
                        <input id="footer_image_file" name="footer_image" type="file" accept="image/jpeg,image/png,image/webp" required>
                    </div>
                    <button class="btn btn-primary btn-sm" type="submit"><?= icon('upload', 15) ?> Upload footer image</button>
                </form>
                <?php if ($footerImageUrl !== ''): ?>
                    <form class="logo-remove-form" method="post" action="/settings.php" data-confirm="Remove this invoice footer image?">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="remove_footer_image">
                        <button class="btn btn-danger btn-sm" type="submit"><?= icon('trash', 15) ?> Remove footer image</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="settings-grid">
    <form method="post" action="/settings.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">

        <div class="card form-card">
            <div class="form-section">
                <div class="form-section-title"><?= icon('file', 15) ?> Garage details</div>
                <div class="form-grid">
                    <div class="form-field">
                        <label for="business_name">Business name <span class="required">*</span></label>
                        <input id="business_name" name="business_name" type="text" value="<?= e($values['business_name']) ?>" maxlength="150" required<?= isset($errors['business_name']) ? ' class="is-invalid"' : '' ?>>
                        <?php if (isset($errors['business_name'])): ?><div class="field-error"><?= e($errors['business_name']) ?></div><?php endif; ?>
                    </div>
                    <div class="form-field">
                        <label for="tax_id">Tax ID <span class="optional">optional</span></label>
                        <input id="tax_id" name="tax_id" type="text" value="<?= e($values['tax_id']) ?>" maxlength="150" placeholder="Company tax identification number">
                    </div>
                    <div class="form-field">
                        <label for="business_phone">Phone <span class="optional">optional</span></label>
                        <input id="business_phone" name="business_phone" type="text" value="<?= e($values['business_phone']) ?>" maxlength="150" placeholder="Workshop phone number">
                    </div>
                    <div class="form-field">
                        <label for="business_email">Email <span class="optional">optional</span></label>
                        <input id="business_email" name="business_email" type="email" value="<?= e($values['business_email']) ?>" maxlength="150" placeholder="service@example.com"<?= isset($errors['business_email']) ? ' class="is-invalid"' : '' ?>>
                        <?php if (isset($errors['business_email'])): ?><div class="field-error"><?= e($errors['business_email']) ?></div><?php endif; ?>
                    </div>
                    <div class="form-field full">
                        <label for="business_address">Address <span class="optional">optional</span></label>
                        <textarea id="business_address" name="business_address" rows="3" maxlength="1500" placeholder="Workshop address shown on the invoice header"><?= e($values['business_address']) ?></textarea>
                    </div>
                </div>
            </div>

            <div class="form-section">
                <div class="form-section-title"><?= icon('receipt', 15) ?> Invoice defaults</div>
                <div class="form-grid">
                    <div class="form-field">
                        <label for="invoice_prefix">Invoice / order prefix</label>
                        <input id="invoice_prefix" name="invoice_prefix" type="text" value="<?= e($values['invoice_prefix']) ?>" maxlength="12" required<?= isset($errors['invoice_prefix']) ? ' class="is-invalid"' : '' ?>>
                        <?php if (isset($errors['invoice_prefix'])): ?><div class="field-error"><?= e($errors['invoice_prefix']) ?></div><?php endif; ?>
                        <div class="form-hint">Used for new order numbers, e.g. PG-20261221-001.</div>
                    </div>
                    <div class="form-field">
                        <label for="tax_rate">Default VAT rate (%)</label>
                        <input id="tax_rate" name="tax_rate" type="number" value="<?= e($values['tax_rate']) ?>" min="0" max="100" step="0.01" required<?= isset($errors['tax_rate']) ? ' class="is-invalid"' : '' ?>>
                        <?php if (isset($errors['tax_rate'])): ?><div class="field-error"><?= e($errors['tax_rate']) ?></div><?php endif; ?>
                        <div class="form-hint">New repair orders start with this rate. Set to 0 if not VAT registered.</div>
                    </div>
                    <div class="form-field">
                        <label for="currency_symbol">Currency symbol</label>
                        <input id="currency_symbol" name="currency_symbol" type="text" value="<?= e($values['currency_symbol']) ?>" maxlength="8" required<?= isset($errors['currency_symbol']) ? ' class="is-invalid"' : '' ?>>
                        <?php if (isset($errors['currency_symbol'])): ?><div class="field-error"><?= e($errors['currency_symbol']) ?></div><?php endif; ?>
                    </div>
                    <div class="form-field">
                        <label for="default_paper">Default bill paper</label>
                        <select id="default_paper" name="default_paper">
                            <?php foreach (print_paper_options() as $paperKey => $paperInfo): ?>
                                <option value="<?= e($paperKey) ?>"<?= $values['default_paper'] === $paperKey ? ' selected' : '' ?>><?= e($paperInfo['choice']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (isset($errors['default_paper'])): ?><div class="field-error"><?= e($errors['default_paper']) ?></div><?php endif; ?>
                    </div>
                    <div class="form-field full">
                        <label for="invoice_footer">Invoice footer message <span class="optional">optional</span></label>
                        <textarea id="invoice_footer" name="invoice_footer" rows="3" maxlength="1500" placeholder="Thank-you message, payment terms or warranty note shown at the bottom of the bill."><?= e($values['invoice_footer']) ?></textarea>
                    </div>
                </div>
            </div>

            <div class="form-actions">
                <button class="btn btn-primary" type="submit"><?= icon('check', 17) ?> Save settings</button>
                <a class="btn btn-secondary" href="/settings.php">Reset</a>
            </div>
        </div>
    </form>

    <aside class="settings-side">
        <div class="card card-body">
            <h3 style="margin-bottom: 12px;">How invoice settings work</h3>
            <div class="tip-list">
                <div class="tip-item"><?= icon('file', 16) ?><span>The garage name, address, phone, email and Tax ID are printed in the invoice header.</span></div>
                <div class="tip-item"><?= icon('receipt', 16) ?><span>Order numbers use the prefix and service date, for example <strong><?= e($values['invoice_prefix'] ?: 'PG') ?>-20261221-001</strong>. Existing numbers do not change.</span></div>
                <div class="tip-item"><?= icon('banknote', 16) ?><span>The default VAT rate is copied to each new repair order. You can change it on an individual order.</span></div>
                <div class="tip-item"><?= icon('printer', 16) ?><span>Every bill can be printed on A4 (210 × 297 mm), A5 (148 × 210 mm) or an 80mm thermal roll, or saved as a PDF.</span></div>
                <div class="tip-item"><?= icon('wrench', 16) ?><span>The invoice footer is suitable for payment terms, warranty information or a thank-you message.</span></div>
                <div class="tip-item"><?= icon('receipt', 16) ?><span>The invoice footer image can be a payment QR code, thank-you mascot or other artwork. It is printed above the footer message.</span></div>
            </div>
        </div>

        <div class="card card-body">
            <h3 style="margin-bottom: 10px;">Database</h3>
            <dl class="definition">
                <div><dt>Database</dt><dd class="mono"><?= e(PG_DB_NAME) ?></dd></div>
                <div style="margin-top: 8px;"><dt>Host</dt><dd class="mono"><?= e(PG_DB_HOST) ?></dd></div>
            </dl>
            <p class="form-hint" style="margin-top: 12px;">Connection details live in <span class="mono">config.php</span>. Back up the database regularly.</p>
        </div>
    </aside>
</div>

<?php
render_footer();
