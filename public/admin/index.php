<?php
declare(strict_types=1);

require __DIR__ . '/../../app/bootstrap.php';
require_admin();

$q = query_str('q');
$statusFilter = query_str('status');
$statusOptions = [
    'pending' => 'Pending verification',
    'active' => 'Active',
    'expiring' => 'Expiring soon',
    'expired' => 'Expired',
    'unset' => 'No expiry set',
];
if ($statusFilter !== '' && !array_key_exists($statusFilter, $statusOptions)) {
    $statusFilter = '';
}

$summaryRows = db()->query('SELECT verified_at, expires_at FROM garages')->fetchAll();
$counts = ['total' => count($summaryRows), 'pending' => 0, 'active' => 0, 'expiring' => 0, 'expired' => 0, 'unset' => 0];
foreach ($summaryRows as $summaryRow) {
    $key = garage_status($summaryRow)['key'];
    if (isset($counts[$key])) {
        $counts[$key]++;
    }
}

$sql = "SELECT g.*,
               (SELECT COUNT(*) FROM users u WHERE u.garage_id = g.id) AS user_count,
               (SELECT COUNT(*) FROM users u WHERE u.garage_id = g.id AND u.role IN ('technician', 'labor')) AS staff_count,
               (SELECT u.name FROM users u WHERE u.garage_id = g.id AND u.role = 'manager' ORDER BY u.id LIMIT 1) AS manager_name,
               (SELECT u.email FROM users u WHERE u.garage_id = g.id AND u.role = 'manager' ORDER BY u.id LIMIT 1) AS manager_email,
               (SELECT COUNT(*) FROM orders o WHERE o.garage_id = g.id) AS order_count,
               (SELECT COUNT(*) FROM vehicles v WHERE v.garage_id = g.id) AS vehicle_count,
               (SELECT COUNT(*) FROM garage_bills b WHERE b.garage_id = g.id) AS bill_count
        FROM garages g";
$params = [];

if ($q !== '') {
    $sql .= " WHERE g.name LIKE ? OR g.email LIKE ? OR g.phone LIKE ?
              OR EXISTS (SELECT 1 FROM users u WHERE u.garage_id = g.id AND u.role = 'manager'
                         AND (u.name LIKE ? OR u.email LIKE ?))";
    $like = '%' . $q . '%';
    $params = [$like, $like, $like, $like, $like];
}
$sql .= ' ORDER BY (g.expires_at IS NULL) ASC, g.expires_at ASC, g.created_at DESC';

$stmt = db()->prepare($sql);
$stmt->execute($params);
$garages = $stmt->fetchAll();
foreach ($garages as &$garageRow) {
    $garageRow['status'] = garage_status($garageRow);
}
unset($garageRow);
if ($statusFilter !== '') {
    $garages = array_values(array_filter($garages, static fn (array $row): bool => $row['status']['key'] === $statusFilter));
}

render_admin_header('Garages', 'admin');
page_heading(
    'Garages',
    'Every registered garage, its manager, team size, subscription status and confirmed expiry date. Open a workspace to use all of its workshop menus.',
    ''
);
?>

<section class="stats-grid stats-grid-5" aria-label="Garage summary">
    <div class="stat-card">
        <span class="stat-icon"><?= icon('building', 21) ?></span>
        <span class="stat-label">Total garages</span>
        <span class="stat-value"><?= $counts['total'] ?></span>
        <span class="stat-hint">All registrations</span>
    </div>
    <div class="stat-card tone-purple">
        <span class="stat-icon"><?= icon('mail-open', 21) ?></span>
        <span class="stat-label">Pending verification</span>
        <span class="stat-value"><?= $counts['pending'] ?></span>
        <span class="stat-hint">Manager email not confirmed</span>
    </div>
    <div class="stat-card tone-green">
        <span class="stat-icon"><?= icon('shield', 21) ?></span>
        <span class="stat-label">Active</span>
        <span class="stat-value"><?= $counts['active'] ?></span>
        <span class="stat-hint">More than <?= PG_EXPIRY_WARNING_DAYS ?> days remaining</span>
    </div>
    <div class="stat-card">
        <span class="stat-icon"><?= icon('clock', 21) ?></span>
        <span class="stat-label">Expiring soon</span>
        <span class="stat-value"><?= $counts['expiring'] ?></span>
        <span class="stat-hint">Within <?= PG_EXPIRY_WARNING_DAYS ?> days</span>
    </div>
    <div class="stat-card tone-red">
        <span class="stat-icon"><?= icon('lock', 21) ?></span>
        <span class="stat-label">Expired</span>
        <span class="stat-value"><?= $counts['expired'] ?></span>
        <span class="stat-hint">Workshop access paused</span>
    </div>
</section>

<form class="filter-bar" action="/admin/" method="get">
    <div class="form-field filter-search">
        <label for="garage-search">Search garages</label>
        <input id="garage-search" type="search" name="q" value="<?= e($q) ?>" placeholder="Garage name, manager, email or phone…">
    </div>
    <div class="form-field">
        <label for="garage-status">Status</label>
        <select id="garage-status" name="status">
            <option value="">All statuses</option>
            <?php foreach ($statusOptions as $key => $label): ?>
                <option value="<?= e($key) ?>"<?= $statusFilter === $key ? ' selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="filter-actions">
        <button class="btn btn-dark" type="submit"><?= icon('search', 16) ?> Filter</button>
        <?php if ($q !== '' || $statusFilter !== ''): ?><a class="btn btn-ghost" href="/admin/">Reset</a><?php endif; ?>
    </div>
    <div class="filter-actions" style="margin-left:auto;">
        <span class="muted small"><?= count($garages) ?> <?= count($garages) === 1 ? 'garage' : 'garages' ?></span>
    </div>
</form>

<div class="card">
    <?php if (!$garages): ?>
        <div class="empty-state empty-state-lg">
            <span class="empty-icon"><?= icon('building', 28) ?></span>
            <h2><?= $q !== '' || $statusFilter !== '' ? 'No garages match these filters' : 'No garages registered yet' ?></h2>
            <p>Garages register themselves. Once a manager confirms their email, the garage appears here for expiry and billing follow-up.</p>
            <?php if ($q !== '' || $statusFilter !== ''): ?><div class="empty-actions"><a class="btn btn-secondary" href="/admin/">Reset filters</a></div><?php endif; ?>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                <tr>
                    <th>Garage</th>
                    <th>Manager</th>
                    <th>Status</th>
                    <th>Verified</th>
                    <th>Expiry date</th>
                    <th class="th-center">Team</th>
                    <th class="th-center">Jobs</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($garages as $garageRow): ?>
                    <?php $gStatus = $garageRow['status']; ?>
                    <tr class="<?= $gStatus['key'] === 'expired' ? 'row-expired' : '' ?>">
                        <td>
                            <div class="cell-main"><a href="/admin/garage.php?id=<?= (int) $garageRow['id'] ?>"><?= data_text($garageRow['name']) ?></a></div>
                            <div class="cell-sub">
                                <?= e($garageRow['phone'] ?: 'No phone') ?>
                                <?php if ($garageRow['email']): ?> · <?= e($garageRow['email']) ?><?php endif; ?>
                            </div>
                        </td>
                        <td>
                            <?php if ($garageRow['manager_name']): ?>
                                <div class="cell-main"><?= data_text($garageRow['manager_name']) ?></div>
                                <div class="cell-sub"><?= e($garageRow['manager_email']) ?></div>
                            <?php else: ?>
                                <span class="soft">No manager account</span>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge <?= e($gStatus['class']) ?>"><span class="badge-dot"></span><?= e($gStatus['label']) ?></span></td>
                        <td class="cell-numeric"><?= $garageRow['verified_at'] ? e(format_date($garageRow['verified_at'])) : '<span class="soft">Pending</span>' ?></td>
                        <td class="cell-numeric">
                            <?php if ($garageRow['expires_at']): ?>
                                <div class="cell-main"><?= e(format_date($garageRow['expires_at'], 'd M Y')) ?></div>
                                <div class="cell-sub"><?= e(garage_days_label($garageRow)) ?></div>
                            <?php else: ?>
                                <span class="soft">Not set</span>
                            <?php endif; ?>
                        </td>
                        <td class="td-center"><?= (int) $garageRow['user_count'] ?></td>
                        <td class="td-center"><?= (int) $garageRow['order_count'] ?></td>
                        <td class="td-right">
                            <div class="cell-actions">
                                <a class="btn btn-sm" href="/admin/garage.php?id=<?= (int) $garageRow['id'] ?>"><?= icon('eye', 15) ?> View</a>
                                <?php render_open_workspace_form((int) $garageRow['id'], 'btn btn-primary btn-sm', 'Open'); ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php
render_admin_footer();
