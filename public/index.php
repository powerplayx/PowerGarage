<?php
declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';
require_tenant_user();

$garageId = tenant_garage_id();
$canOperate = can_manage_operations();
$canChangeSettings = can_manage_settings();
$today = date('Y-m-d');
$businessName = setting('business_name', 'PowerGarage');

$stmt = db()->prepare("SELECT COUNT(*) FROM orders WHERE garage_id = ? AND service_date = ? AND status <> 'cancelled'");
$stmt->execute([$garageId, $today]);
$todayOrderCount = (int) $stmt->fetchColumn();

$stmt = db()->prepare("SELECT COUNT(*) FROM orders WHERE garage_id = ? AND status = 'in_progress'");
$stmt->execute([$garageId]);
$activeJobs = (int) $stmt->fetchColumn();

$stmt = db()->prepare(
    "SELECT COALESCE(SUM(p.amount), 0)
     FROM payments p JOIN orders o ON o.id = p.order_id
     WHERE p.paid_at = ? AND o.garage_id = ? AND o.status <> 'cancelled'"
);
$stmt->execute([$today, $garageId]);
$collectedToday = (float) $stmt->fetchColumn();

$outstandingOrders = fetch_orders(['exclude_cancelled' => true]);
$outstandingTotal = 0.0;
$unpaidCount = 0;
foreach ($outstandingOrders as $order) {
    $totals = $order['totals'];
    $outstandingTotal += $totals['balance'];
    if ($totals['balance'] > 0.004) {
        $unpaidCount++;
    }
}

$todayOrders = fetch_orders(['from' => $today, 'to' => $today]);
$todayOrders = array_values(array_filter($todayOrders, static fn (array $o): bool => $o['status'] !== 'cancelled'));

$weekStart = date('Y-m-d', strtotime('-6 days'));
$weekOrders = fetch_orders(['from' => $weekStart, 'to' => $today, 'exclude_cancelled' => true]);
$weekDays = [];
for ($i = 6; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-{$i} days"));
    $weekDays[$date] = ['date' => $date, 'count' => 0, 'billed' => 0.0];
}
foreach ($weekOrders as $order) {
    $date = $order['service_date'];
    if (isset($weekDays[$date])) {
        $weekDays[$date]['count']++;
        $weekDays[$date]['billed'] += (float) $order['totals']['total'];
    }
}
$maxDayCount = max(1, max(array_map(static fn (array $d): int => $d['count'], $weekDays)));

$stmt = db()->prepare(
    'SELECT c.*,
            (SELECT COUNT(*) FROM vehicles v WHERE v.customer_id = c.id) AS vehicle_count,
            (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.id) AS order_count
     FROM customers c WHERE c.garage_id = ? ORDER BY c.created_at DESC, c.id DESC LIMIT 5'
);
$stmt->execute([$garageId]);
$recentCustomers = $stmt->fetchAll();

$stmt = db()->prepare('SELECT COUNT(*) FROM customers WHERE garage_id = ?');
$stmt->execute([$garageId]);
$customerCount = (int) $stmt->fetchColumn();
$stmt = db()->prepare('SELECT COUNT(*) FROM vehicles WHERE garage_id = ?');
$stmt->execute([$garageId]);
$vehicleCount = (int) $stmt->fetchColumn();

$hour = (int) date('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');

render_header('Dashboard', 'dashboard');
?>

<?php if (trim(setting('business_address')) === '' || trim(setting('business_phone')) === ''): ?>
    <div class="flash flash-warning" role="status">
        <span class="flash-icon"><?= icon('alert', 18) ?></span>
        <span class="flash-text">Your garage address and phone are not set yet. <?php if ($canChangeSettings): ?>Add them in <a href="/settings.php">Settings</a><?php else: ?>Ask your garage manager to add them in Settings<?php endif; ?> so customer bills have the correct business details.</span>
    </div>
<?php endif; ?>

<section class="hero-panel">
    <div>
        <span class="hero-kicker"><?= icon('calendar', 14) ?> <?= e(localize_date_string(date('l, j F Y'))) ?></span>
        <h1><?= e($greeting) ?>. Let’s keep the workshop moving.</h1>
        <p><?= data_text($businessName) ?> has <?= $todayOrderCount ?> <?= $todayOrderCount === 1 ? 'job' : 'jobs' ?> on the board today and <?= $unpaidCount ?> <?= $unpaidCount === 1 ? 'invoice' : 'invoices' ?> still waiting for payment.</p>
    </div>
    <div class="hero-actions">
        <?php if ($canOperate): ?><a class="btn btn-primary" href="/order_form.php"><?= icon('plus', 17) ?> New repair order</a><?php endif; ?>
        <a class="btn" href="/customers.php"><?= icon('users', 17) ?> Customers</a>
        <a class="btn" href="/orders.php"><?= icon('wrench', 17) ?> All records</a>
    </div>
</section>

<section class="stats-grid" aria-label="Workshop overview">
    <?= stat_card("Today's repair orders", number_format($todayOrderCount), 'wrench', 'Excluding cancelled jobs', 'brand', '/orders.php?from=' . e($today) . '&to=' . e($today)) ?>
    <?= stat_card('In progress', number_format($activeJobs), 'gauge', 'Jobs currently on the lift', 'blue', '/orders.php?status=in_progress') ?>
    <?= stat_card('Collected today', money($collectedToday), 'banknote', 'Payments recorded today', 'green') ?>
    <?= stat_card('Outstanding balance', money($outstandingTotal), 'receipt', $unpaidCount . ' ' . ($unpaidCount === 1 ? 'invoice' : 'invoices') . ' with a balance', 'red') ?>
</section>

<div class="dashboard-grid">
    <div class="dashboard-main">
        <div class="card mb-3">
            <div class="card-header">
                <div>
                    <h2>Today’s workshop board</h2>
                    <p class="card-subtitle"><?= e(localize_date_string(date('l, j F Y'))) ?> · <?= count($todayOrders) ?> <?= count($todayOrders) === 1 ? 'record' : 'records' ?></p>
                </div>
                <?php if ($canOperate): ?><a class="btn btn-sm" href="/order_form.php"><?= icon('plus', 15) ?> New job</a><?php endif; ?>
            </div>
            <div class="card-body flush">
                <?php if (!$todayOrders): ?>
                    <div class="empty-state">
                        <span class="empty-icon"><?= icon('calendar', 26) ?></span>
                        <h3>No repair orders for today</h3>
                        <p>Create a repair order when a customer drops off a vehicle. Every record is grouped by service date.</p>
                        <div class="empty-actions">
                            <?php if ($canOperate): ?><a class="btn btn-primary btn-sm" href="/order_form.php"><?= icon('plus', 15) ?> New repair order</a><?php else: ?><a class="btn btn-primary btn-sm" href="/orders.php"><?= icon('wrench', 15) ?> View all records</a><?php endif; ?>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="data-table">
                            <thead>
                            <tr>
                                <th>Order</th>
                                <th>Customer</th>
                                <th>Vehicle</th>
                                <th>Status</th>
                                <th class="th-right">Billed</th>
                                <th></th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($todayOrders as $order): ?>
                                <?php $totals = $order['totals']; ?>
                                <tr>
                                    <td>
                                        <div class="cell-main"><a href="/order_view.php?id=<?= (int) $order['id'] ?>" class="mono"><?= e($order['order_no']) ?></a></div>
                                        <div class="cell-sub"><?= $order['item_count'] ?> <?= (int) $order['item_count'] === 1 ? 'line item' : 'line items' ?></div>
                                    </td>
                                    <td>
                                        <div class="cell-main"><a href="/customer_view.php?id=<?= (int) $order['customer_id'] ?>"><?= data_text($order['customer_name']) ?></a></div>
                                        <div class="cell-sub"><?= e($order['customer_phone']) ?></div>
                                    </td>
                                    <td>
                                        <div class="cell-main"><?= data_text(plate_text($order)) ?></div>
                                        <div class="cell-sub"><?= data_text(vehicle_name($order)) ?></div>
                                    </td>
                                    <td><?= status_badge($order['status']) ?></td>
                                    <td class="td-right cell-numeric">
                                        <div class="cell-main"><?= money($totals['total']) ?></div>
                                        <div class="cell-sub"><?= $totals['balance'] > 0.004 ? 'Balance ' . money($totals['balance']) : 'Paid' ?></div>
                                    </td>
                                    <td class="td-right">
                                        <a class="icon-btn" href="/order_view.php?id=<?= (int) $order['id'] ?>" aria-label="Open <?= e($order['order_no']) ?>"><?= icon('arrow-right', 17) ?></a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
            <div class="card-footer">
                <a href="/orders.php">View all repair orders grouped by day <?= icon('arrow-right', 14) ?></a>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div>
                    <h2>Last 7 days</h2>
                    <p class="card-subtitle">Non-cancelled repair orders per service day</p>
                </div>
                <a class="btn btn-sm btn-ghost" href="/orders.php">Open daily records</a>
            </div>
            <div class="card-body">
                <div class="bar-chart" role="img" aria-label="Repair orders per day for the last seven days">
                    <?php foreach ($weekDays as $day): ?>
                        <?php $height = $day['count'] > 0 ? max(6, round($day['count'] / $maxDayCount * 100)) : 0; ?>
                        <a class="bar-col<?= $day['date'] === $today ? ' is-today' : '' ?>" href="/orders.php?from=<?= e($day['date']) ?>&to=<?= e($day['date']) ?>" title="<?= e(localize_date_string(date('l, j F', strtotime($day['date'])))) ?>: <?= $day['count'] ?> jobs, <?= e(money($day['billed'])) ?> billed">
                            <span class="bar-value"><?= $day['count'] ?></span>
                            <span class="bar-track"><span class="bar-fill" style="--bar: <?= $height ?>%"></span></span>
                            <span class="bar-label"><?= e(localize_date_string(date('D', strtotime($day['date'])))) ?><br><?= e(localize_date_string(date('j M', strtotime($day['date'])))) ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <aside class="dashboard-aside">
        <div class="card">
            <div class="card-header"><div><h2>Quick actions</h2></div></div>
            <div class="card-body">
                <div class="quick-links">
                    <?php if ($canOperate): ?>
                        <a class="quick-link" href="/customer_form.php"><?= icon('user-plus', 18) ?> Add customer</a>
                        <a class="quick-link" href="/vehicle_form.php"><?= icon('car', 18) ?> Add vehicle</a>
                        <a class="quick-link" href="/order_form.php"><?= icon('wrench', 18) ?> New order</a>
                        <a class="quick-link" href="/search.php"><?= icon('search', 18) ?> Find a record</a>
                    <?php else: ?>
                        <a class="quick-link" href="/orders.php"><?= icon('wrench', 18) ?> Repair orders</a>
                        <a class="quick-link" href="/search.php"><?= icon('search', 18) ?> Find a record</a>
                    <?php endif; ?>
                </div>
                <div class="totals-divider"></div>
                <div class="mini-list">
                    <a class="mini-item" href="/orders.php?status=in_progress">
                        <span class="avatar alt"><?= icon('gauge', 17) ?></span>
                        <span class="mini-body">
                            <span class="mini-title">Jobs in progress</span>
                            <span class="mini-sub">Currently being worked on</span>
                        </span>
                        <span class="mini-side"><strong><?= $activeJobs ?></strong></span>
                    </a>
                    <a class="mini-item" href="/customers.php">
                        <span class="avatar"><?= icon('users', 17) ?></span>
                        <span class="mini-body">
                            <span class="mini-title">Customer records</span>
                            <span class="mini-sub">Names, mobiles and service history</span>
                        </span>
                        <span class="mini-side"><strong><?= $customerCount ?></strong></span>
                    </a>
                    <a class="mini-item" href="/vehicles.php">
                        <span class="avatar"><?= icon('car', 17) ?></span>
                        <span class="mini-body">
                            <span class="mini-title">Vehicles on file</span>
                            <span class="mini-sub">Searchable by car plate</span>
                        </span>
                        <span class="mini-side"><strong><?= $vehicleCount ?></strong></span>
                    </a>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div>
                    <h2>Recently added customers</h2>
                    <p class="card-subtitle">Newest customer records</p>
                </div>
                <a class="btn btn-sm btn-ghost" href="/customers.php">All</a>
            </div>
            <div class="card-body">
                <?php if (!$recentCustomers): ?>
                    <div class="empty-state" style="padding: 20px 6px;">
                        <span class="empty-icon"><?= icon('users', 24) ?></span>
                        <h3>No customers yet</h3>
                        <p>Add your first customer to start creating repair orders.</p>
                        <div class="empty-actions"><?php if ($canOperate): ?><a class="btn btn-primary btn-sm" href="/customer_form.php"><?= icon('plus', 15) ?> Add customer</a><?php endif; ?></div>
                    </div>
                <?php else: ?>
                    <div class="mini-list">
                        <?php foreach ($recentCustomers as $customer): ?>
                            <a class="mini-item" href="/customer_view.php?id=<?= (int) $customer['id'] ?>">
                                <span class="avatar<?= ((int) $customer['id'] % 2) ? ' alt' : '' ?>"><?= data_text(initials($customer['name'])) ?></span>
                                <span class="mini-body">
                                    <span class="mini-title"><?= data_text($customer['name']) ?></span>
                                    <span class="mini-sub"><?= e($customer['phone']) ?> · <?= (int) $customer['vehicle_count'] ?> <?= (int) $customer['vehicle_count'] === 1 ? 'vehicle' : 'vehicles' ?></span>
                                </span>
                                <span class="mini-side"><?= icon('chevron-right', 16) ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </aside>
</div>

<?php
render_footer();
