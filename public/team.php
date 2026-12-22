<?php
declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';
require_manager();

$garageId = tenant_garage_id();
$garage = current_garage();

$stmt = db()->prepare(
    "SELECT * FROM users
     WHERE garage_id = ? AND role IN ('technician', 'labor')
     ORDER BY is_active DESC, role ASC, name ASC"
);
$stmt->execute([$garageId]);
$team = $stmt->fetchAll();

$activeCount = count(array_filter($team, static fn (array $member): bool => (bool) $member['is_active']));
$technicianCount = count(array_filter($team, static fn (array $member): bool => $member['role'] === 'technician'));
$laborCount = count(array_filter($team, static fn (array $member): bool => $member['role'] === 'labor'));

render_header('Team', 'team');
$teamActions = '<a class="btn btn-primary" href="/user_form.php">' . icon('user-plus', 17) . ' Add team member</a>';
if (is_admin()) {
    $teamActions .= '<a class="btn btn-secondary" href="/admin/manager.php?id=' . (int) $garageId . '">' . icon('key', 17) . ' Manage manager account</a>';
}
page_heading(
    'Team',
    'Create and manage Technician and Labor accounts for ' . data_marker($garage['name']) . '.',
    $teamActions
);
?>

<section class="stats-grid stats-grid-3" aria-label="Team overview">
    <div class="stat-card tone-blue">
        <span class="stat-icon"><?= icon('wrench', 21) ?></span>
        <span class="stat-label">Technicians</span>
        <span class="stat-value"><?= $technicianCount ?></span>
        <span class="stat-hint">Can manage repair orders and items</span>
    </div>
    <div class="stat-card tone-teal">
        <span class="stat-icon"><?= icon('user-check', 21) ?></span>
        <span class="stat-label">Labor accounts</span>
        <span class="stat-value"><?= $laborCount ?></span>
        <span class="stat-hint">Can view jobs and update work notes</span>
    </div>
    <div class="stat-card">
        <span class="stat-icon"><?= icon('user-check', 21) ?></span>
        <span class="stat-label">Active accounts</span>
        <span class="stat-value"><?= $activeCount ?></span>
        <span class="stat-hint"><?= count($team) ?> <?= count($team) === 1 ? 'member' : 'members' ?> in total</span>
    </div>
</section>

<div class="grid grid-sidebar">
    <div class="card">
        <div class="card-header">
            <div>
                <h2>Workshop team</h2>
                <p class="card-subtitle">Technician and Labor accounts for this garage</p>
            </div>
            <a class="btn btn-sm" href="/user_form.php"><?= icon('plus', 15) ?> Add member</a>
        </div>
        <div class="card-body flush">
            <?php if (!$team): ?>
                <div class="empty-state">
                    <span class="empty-icon"><?= icon('users', 26) ?></span>
                    <h3>No team members yet</h3>
                    <p>Create a Technician or Labor account so staff can sign in to this garage without sharing the manager password.</p>
                    <div class="empty-actions"><a class="btn btn-primary btn-sm" href="/user_form.php"><?= icon('user-plus', 15) ?> Add team member</a></div>
                </div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                        <tr>
                            <th>Team member</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Added</th>
                            <th></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($team as $member): ?>
                            <tr>
                                <td>
                                    <div class="cell-main"><a href="/user_form.php?id=<?= (int) $member['id'] ?>"><?= data_text($member['name']) ?></a></div>
                                    <div class="cell-sub"><?= e($member['email']) ?></div>
                                </td>
                                <td><?= role_badge((string) $member['role']) ?></td>
                                <td>
                                    <?php if ((int) $member['is_active']): ?>
                                        <span class="badge badge-green"><span class="badge-dot"></span>Active</span>
                                    <?php else: ?>
                                        <span class="badge badge-neutral"><span class="badge-dot"></span>Inactive</span>
                                    <?php endif; ?>
                                </td>
                                <td class="cell-numeric"><?= e(format_date($member['created_at'])) ?></td>
                                <td class="td-right">
                                    <div class="cell-actions">
                                        <a class="icon-btn" href="/user_form.php?id=<?= (int) $member['id'] ?>" aria-label="Edit <?= data_text($member['name']) ?>" title="Edit team member"><?= icon('pencil', 16) ?></a>
                                    </div>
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
            <h3 style="margin-bottom: 12px;">What each role can do</h3>
            <div class="tip-list">
                <div class="tip-item"><?= icon('wrench', 16) ?><span><strong>Technician</strong> — create and edit customers, vehicles, repair orders and line items, and update job status/work notes. No payments, deletions, settings or team management.</span></div>
                <div class="tip-item"><?= icon('user-check', 16) ?><span><strong>Labor</strong> — view customers, vehicles and orders, and update the job status, diagnosis and mechanic. No pricing edits, payments, deletions, settings or team management.</span></div>
                <div class="tip-item"><?= icon('shield', 16) ?><span><strong>Garage Manager</strong> — full access for this garage, including payments, settings, team management and billing.</span></div>
            </div>
        </div>
        <div class="card card-body">
            <h3 style="margin-bottom: 8px;">Need another manager?</h3>
            <p class="small muted">Each garage has one manager account, created when the garage registers. Create Technician or Labor accounts for the rest of the team.</p>
        </div>
    </aside>
</div>

<?php
render_footer();
