<?php
declare(strict_types=1);

require __DIR__ . '/../../app/bootstrap.php';
require_admin();

$garageId = request_id();
$garage = garage_by_id($garageId);
if (!$garage) {
    abort_admin_not_found('Garage not found', 'That garage record does not exist.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (post_str('action') === 'attach_bill') {
        $expiresOn = post_str('expires_on');
        $note = clean_text(post_str('note'), 500);
        $errors = [];

        if ($expiresOn === '' || !valid_date($expiresOn)) {
            $errors[] = 'Choose the expiry date confirmed by this bill.';
        }

        $upload = store_garage_bill_upload($_FILES['bill'] ?? [], $garageId);
        if (!$upload['ok']) {
            $errors[] = $upload['error'];
        }

        if ($errors) {
            foreach ($errors as $error) {
                flash('error', $error);
            }
            redirect('/admin/garage.php?id=' . $garageId);
        }

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO garage_bills (garage_id, expires_on, file_path, original_name, mime_type, file_size, file_sha256, note, uploaded_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $garageId,
                $expiresOn,
                $upload['file_path'],
                $upload['original_name'],
                $upload['mime_type'],
                $upload['file_size'],
                $upload['file_sha256'],
                $note,
                (int) current_user()['id'],
            ]);

            $stmt = $pdo->prepare('UPDATE garages SET expires_at = ? WHERE id = ?');
            $stmt->execute([$expiresOn, $garageId]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            @unlink(PG_STORAGE_DIR . '/' . $upload['file_path']);
            throw $e;
        }

        flash('success', 'Bill attached. The expiry date for ' . data_marker($garage['name']) . ' is now ' . format_date($expiresOn) . '.');
        redirect('/admin/garage.php?id=' . $garageId);
    }

    flash('error', 'Unknown action.');
    redirect('/admin/garage.php?id=' . $garageId);
}

$manager = fetch_one("SELECT * FROM users WHERE garage_id = ? AND role = 'manager' ORDER BY id LIMIT 1", [$garageId]);
$staffStmt = db()->prepare("SELECT * FROM users WHERE garage_id = ? AND role IN ('technician', 'labor') ORDER BY role, name");
$staffStmt->execute([$garageId]);
$staff = $staffStmt->fetchAll();

$countStmt = db()->prepare('SELECT COUNT(*) FROM users WHERE garage_id = ?');
$countStmt->execute([$garageId]);
$counts['users'] = (int) $countStmt->fetchColumn();
$countStmt = db()->prepare('SELECT COUNT(*) FROM orders WHERE garage_id = ?');
$countStmt->execute([$garageId]);
$counts['orders'] = (int) $countStmt->fetchColumn();
$countStmt = db()->prepare('SELECT COUNT(*) FROM vehicles WHERE garage_id = ?');
$countStmt->execute([$garageId]);
$counts['vehicles'] = (int) $countStmt->fetchColumn();
$countStmt = db()->prepare('SELECT COUNT(*) FROM customers WHERE garage_id = ?');
$countStmt->execute([$garageId]);
$counts['customers'] = (int) $countStmt->fetchColumn();

$stmt = db()->prepare(
    'SELECT b.*, u.name AS uploader_name
     FROM garage_bills b
     JOIN users u ON u.id = b.uploaded_by
     WHERE b.garage_id = ?
     ORDER BY b.created_at DESC, b.id DESC'
);
$stmt->execute([$garageId]);
$bills = $stmt->fetchAll();

$status = garage_status($garage);

render_admin_header(data_marker($garage['name']), 'admin');
?>
<a class="back-link" href="/admin/"><?= icon('arrow-left', 15) ?> All garages</a>

<div class="detail-top">
    <div>
        <div class="detail-title-row">
            <h1><?= data_text($garage['name']) ?></h1>
            <span class="badge <?= e($status['class']) ?>"><span class="badge-dot"></span><?= e($status['label']) ?></span>
            <span class="pill">Garage #<?= (int) $garage['id'] ?></span>
        </div>
        <div class="detail-meta">
            <span><?= icon('building', 14) ?><?= $garage['phone'] !== '' ? e($garage['phone']) : 'No phone' ?></span>
            <?php if ($garage['email']): ?><span><?= icon('mail', 14) ?><?= e($garage['email']) ?></span><?php endif; ?>
            <span><?= icon('calendar', 14) ?><?= $garage['expires_at'] ? 'Expires ' . e(format_date($garage['expires_at'], 'd M Y')) : 'Expiry not set' ?></span>
        </div>
    </div>
    <div class="page-actions">
        <?php render_open_workspace_form((int) $garage['id'], 'btn btn-primary', 'Open workspace'); ?>
    </div>
</div>

<?php if (empty($garage['verified_at'])): ?>
    <div class="flash flash-info" role="status">
        <span class="flash-icon"><?= icon('mail-open', 18) ?></span>
        <span class="flash-text">The manager has not completed email verification yet. You may still attach a bill and set an expiry date; the stored expiry will be kept when the email is verified.</span>
    </div>
<?php endif; ?>

<section class="stats-grid" aria-label="Garage summary">
    <div class="stat-card">
        <span class="stat-icon"><?= icon('shield', 21) ?></span>
        <span class="stat-label">Subscription</span>
        <span class="stat-value" style="font-size: 21px;"><?= e($status['label']) ?></span>
        <span class="stat-hint"><?= e(garage_days_label($garage)) ?></span>
    </div>
    <div class="stat-card tone-blue">
        <span class="stat-icon"><?= icon('calendar', 21) ?></span>
        <span class="stat-label">Expiry date</span>
        <span class="stat-value" style="font-size: 21px;"><?= $garage['expires_at'] ? e(format_date($garage['expires_at'], 'd M Y')) : 'Not set' ?></span>
        <span class="stat-hint"><?= $garage['verified_at'] ? 'Verified ' . e(format_date($garage['verified_at'])) : 'Not verified yet' ?></span>
    </div>
    <div class="stat-card tone-green">
        <span class="stat-icon"><?= icon('users', 21) ?></span>
        <span class="stat-label">Team accounts</span>
        <span class="stat-value"><?= $counts['users'] ?></span>
        <span class="stat-hint">Manager and staff</span>
    </div>
    <div class="stat-card">
        <span class="stat-icon"><?= icon('wrench', 21) ?></span>
        <span class="stat-label">Repair orders</span>
        <span class="stat-value"><?= $counts['orders'] ?></span>
        <span class="stat-hint"><?= $counts['customers'] ?> <?= $counts['customers'] === 1 ? 'customer' : 'customers' ?> · <?= $counts['vehicles'] ?> <?= $counts['vehicles'] === 1 ? 'vehicle' : 'vehicles' ?></span>
    </div>
</section>

<div class="grid grid-sidebar">
    <div>
        <div class="card form-card">
            <div class="form-section">
                <div class="form-section-title"><?= icon('upload', 15) ?> Attach subscription bill</div>
                <form method="post" action="/admin/garage.php?id=<?= $garageId ?>" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="attach_bill">
                    <div class="form-grid">
                        <div class="form-field">
                            <label for="expires_on">Expiry date confirmed by this bill <span class="required">*</span></label>
                            <input id="expires_on" name="expires_on" type="date" value="<?= e($garage['expires_at'] ?: date('Y-m-d')) ?>" required>
                            <div class="form-hint">A past date marks the garage expired and pauses workshop access. A future date restores access.</div>
                        </div>
                        <div class="form-field">
                            <label for="bill">Bill file <span class="required">*</span></label>
                            <input id="bill" name="bill" type="file" accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp" required>
                            <div class="upload-help">PDF, JPG, PNG or WebP, up to 5 MB.</div>
                        </div>
                        <div class="form-field full">
                            <label for="note">Note <span class="optional">optional</span></label>
                            <input id="note" name="note" type="text" maxlength="500" placeholder="e.g. Invoice 2026-0142, paid 21 Dec 2026">
                        </div>
                    </div>
                    <div class="form-actions">
                        <button class="btn btn-primary" type="submit"><?= icon('upload', 16) ?> Attach bill &amp; set expiry</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div>
                    <h2>Bill history</h2>
                    <p class="card-subtitle"><?= count($bills) ?> <?= count($bills) === 1 ? 'bill' : 'bills' ?> attached for this garage</p>
                </div>
            </div>
            <div class="card-body flush">
                <?php if (!$bills): ?>
                    <div class="empty-state">
                        <span class="empty-icon"><?= icon('receipt', 26) ?></span>
                        <h3>No bills attached yet</h3>
                        <p>Attach the subscription bill and expiry date. The garage manager will be able to download it from their Billing page.</p>
                    </div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="data-table">
                            <thead>
                            <tr>
                                <th>Attached</th>
                                <th>Expiry confirmed</th>
                                <th>Bill</th>
                                <th>Note</th>
                                <th>By</th>
                                <th></th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($bills as $bill): ?>
                                <tr>
                                    <td class="cell-numeric"><?= e(format_date($bill['created_at'], 'd M Y H:i')) ?></td>
                                    <td><span class="badge badge-amber"><?= e(format_date($bill['expires_on'], 'd M Y')) ?></span></td>
                                    <td>
                                        <div class="cell-main"><?= e($bill['original_name']) ?></div>
                                        <div class="cell-sub"><?= e(strtoupper(pathinfo($bill['original_name'], PATHINFO_EXTENSION))) ?> · <?= e(format_file_size((int) $bill['file_size'])) ?></div>
                                    </td>
                                    <td><?= $bill['note'] !== '' ? e($bill['note']) : '<span class="soft">—</span>' ?></td>
                                    <td><?= e($bill['uploader_name']) ?></td>
                                    <td class="td-right"><a class="btn btn-sm" href="/bill_download.php?id=<?= (int) $bill['id'] ?>"><?= icon('download', 15) ?> Download</a></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <aside class="order-aside">
        <div class="card card-body">
            <h3 style="margin-bottom: 12px;">Garage information</h3>
            <dl class="definition">
                <div><dt>Registered</dt><dd><?= e(format_datetime($garage['created_at'])) ?></dd></div>
                <div style="margin-top: 10px;"><dt>Email verified</dt><dd><?= $garage['verified_at'] ? e(format_datetime($garage['verified_at'])) : '<span class="soft">Not yet</span>' ?></dd></div>
                <div style="margin-top: 10px;"><dt>Phone</dt><dd><?= $garage['phone'] !== '' ? e($garage['phone']) : '—' ?></dd></div>
                <div style="margin-top: 10px;"><dt>Email</dt><dd><?= $garage['email'] !== '' ? e($garage['email']) : '—' ?></dd></div>
                <div style="margin-top: 10px;"><dt>Address</dt><dd><?= trim((string) ($garage['address'] ?? '')) !== '' ? nl2br(e($garage['address'])) : '—' ?></dd></div>
            </dl>
        </div>

        <div class="card card-body">
            <h3 style="margin-bottom: 12px;">Garage manager</h3>
            <?php if ($manager): ?>
                <div class="mini-item" style="padding: 0; border: 0;">
                    <span class="avatar"><?= data_text(initials($manager['name'])) ?></span>
                    <span class="mini-body">
                        <span class="mini-title"><?= data_text($manager['name']) ?></span>
                        <span class="mini-sub"><?= e($manager['email']) ?></span>
                    </span>
                </div>
                <div class="form-hint" style="margin-top: 12px;">
                    Email <?= !empty($manager['email_verified_at']) ? '<span class="badge badge-green">Verified</span>' : '<span class="badge badge-amber">Pending</span>' ?><?= (int) $manager['is_active'] ? '' : ' · <span class="badge badge-neutral">Inactive</span>' ?>
                </div>
                <a class="btn btn-secondary btn-sm" style="margin-top: 12px;" href="/admin/manager.php?id=<?= $garageId ?>"><?= icon('key', 15) ?> Manage manager account</a>
            <?php else: ?>
                <p class="muted small">No manager account is linked to this garage.</p>
            <?php endif; ?>
        </div>

        <div class="card card-body">
            <h3 style="margin-bottom: 12px;">Team members</h3>
            <?php if (!$staff): ?>
                <p class="muted small">No Technician or Labor accounts have been created yet.</p>
            <?php else: ?>
                <div class="mini-list">
                    <?php foreach ($staff as $member): ?>
                        <div class="mini-item" style="padding: 9px 0;">
                            <span class="avatar<?= $member['role'] === 'labor' ? ' alt' : '' ?>"><?= data_text(initials($member['name'])) ?></span>
                            <span class="mini-body">
                                <span class="mini-title"><?= data_text($member['name']) ?></span>
                                <span class="mini-sub"><?= e(role_label((string) $member['role'])) ?> · <?= e($member['email']) ?></span>
                            </span>
                            <?php if (!(int) $member['is_active']): ?><span class="mini-side"><span class="badge badge-neutral">Inactive</span></span><?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </aside>
</div>

<?php
render_admin_footer();
