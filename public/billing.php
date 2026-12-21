<?php
declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';

$user = require_tenant_user(true);
$garage = current_garage();

if (!$garage) {
    redirect('/login.php');
}

if (!is_manager($user) && !is_admin($user)) {
    if (garage_is_expired($garage)) {
        redirect('/expired.php');
    }
    flash('error', 'Only the garage manager can view billing and expiry records.');
    redirect('/');
}

$garageId = (int) $garage['id'];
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
$manager = fetch_one("SELECT name, email FROM users WHERE garage_id = ? AND role = 'manager' ORDER BY id LIMIT 1", [$garageId]);

render_header('Billing & expiry', 'billing');
page_heading(
    'Billing & expiry',
    'Subscription status, confirmed expiry date and bills attached by the platform administrator for ' . data_marker($garage['name']) . '.',
    '<a class="btn btn-secondary" href="/account.php">' . icon('user', 16) . ' Account</a>'
);
?>

<?php if (garage_is_expired($garage)): ?>
    <div class="flash flash-error" role="status">
        <span class="flash-icon"><?= icon('lock', 18) ?></span>
        <span class="flash-text"><strong>Workshop access is paused.</strong> The subscription expired on <?= e(format_date($garage['expires_at'])) ?>. Ask the platform administrator to attach a bill with a new expiry date.</span>
    </div>
<?php elseif ($status['key'] === 'expiring'): ?>
    <div class="flash flash-warning" role="status">
        <span class="flash-icon"><?= icon('alert', 18) ?></span>
        <span class="flash-text">Your subscription is expiring soon. The administrator should confirm the next expiry date before <?= e(format_date($garage['expires_at'])) ?>.</span>
    </div>
<?php endif; ?>

<section class="stats-grid stats-grid-3" aria-label="Subscription summary">
    <div class="stat-card tone-<?= $status['key'] === 'expired' ? 'red' : ($status['key'] === 'expiring' ? 'brand' : 'green') ?>">
        <span class="stat-icon"><?= icon('shield', 21) ?></span>
        <span class="stat-label">Subscription status</span>
        <span class="stat-value" style="font-size: 21px;"><?= e($status['label']) ?></span>
        <span class="stat-hint"><?= e(garage_days_label($garage)) ?></span>
    </div>
    <div class="stat-card tone-blue">
        <span class="stat-icon"><?= icon('calendar', 21) ?></span>
        <span class="stat-label">Expiry date</span>
        <span class="stat-value" style="font-size: 21px;"><?= $garage['expires_at'] ? e(format_date($garage['expires_at'], 'd M Y')) : 'Not set' ?></span>
        <span class="stat-hint">Confirmed by the latest attached bill</span>
    </div>
    <div class="stat-card">
        <span class="stat-icon"><?= icon('receipt', 21) ?></span>
        <span class="stat-label">Bills on file</span>
        <span class="stat-value"><?= count($bills) ?></span>
        <span class="stat-hint">Attached by the platform administrator</span>
    </div>
</section>

<div class="grid grid-sidebar">
    <div class="card">
        <div class="card-header">
            <div>
                <h2>Subscription bills</h2>
                <p class="card-subtitle">Each bill confirms the expiry date shown beside it</p>
            </div>
        </div>
        <div class="card-body flush">
            <?php if (!$bills): ?>
                <div class="empty-state">
                    <span class="empty-icon"><?= icon('receipt', 26) ?></span>
                    <h3>No bills attached yet</h3>
                    <p>The administrator attaches the confirmed subscription bill and expiry date. It will appear here for the garage manager to download.</p>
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
                                <td class="td-right">
                                    <a class="btn btn-sm" href="/bill_download.php?id=<?= (int) $bill['id'] ?>"><?= icon('download', 15) ?> Download</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <aside class="order-aside">
        <div class="card card-body">
            <h3 style="margin-bottom: 12px;">Subscription details</h3>
            <dl class="definition">
                <div><dt>Garage</dt><dd><?= data_text($garage['name']) ?></dd></div>
                <div style="margin-top: 10px;"><dt>Verified</dt><dd><?= $garage['verified_at'] ? e(format_datetime($garage['verified_at'])) : 'Pending' ?></dd></div>
                <div style="margin-top: 10px;"><dt>Expires</dt><dd><?= $garage['expires_at'] ? e(format_date($garage['expires_at'], 'l, j F Y')) : 'Not set' ?></dd></div>
                <div style="margin-top: 10px;"><dt>Manager</dt><dd><?= $manager ? data_text($manager['name']) . '<br><span class="small muted">' . e($manager['email']) . '</span>' : '—' ?></dd></div>
            </dl>
        </div>
        <div class="card card-body">
            <h3 style="margin-bottom: 8px;">How renewals work</h3>
            <p class="small muted">The platform administrator attaches a subscription bill and records the expiry date it confirms. Once a future expiry date is saved, workshop access resumes automatically.</p>
        </div>
    </aside>
</div>

<?php
render_footer();
