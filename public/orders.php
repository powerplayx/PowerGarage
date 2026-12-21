<?php
declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';
require_tenant_user();

$canOperate = can_manage_operations();
$q = query_str('q');
$status = query_str('status');
if (!array_key_exists($status, order_statuses())) {
    $status = '';
}
$from = query_str('from');
$to = query_str('to');
if ($from !== '' && !valid_date($from)) {
    $from = '';
}
if ($to !== '' && !valid_date($to)) {
    $to = '';
}

$filters = ['q' => $q, 'status' => $status, 'from' => $from, 'to' => $to];
$orders = fetch_orders($filters);
$grouped = group_orders_by_day($orders);

$recordCount = count($orders);
$billedTotal = 0.0;
$collectedTotal = 0.0;
$outstandingTotal = 0.0;
foreach ($orders as $order) {
    if ($order['status'] === 'cancelled') {
        continue;
    }
    $billedTotal += (float) $order['totals']['total'];
    $collectedTotal += (float) $order['totals']['paid'];
    $outstandingTotal += (float) $order['totals']['balance'];
}

$hasFilters = $q !== '' || $status !== '' || $from !== '' || $to !== '';
$recordWord = $recordCount === 1 ? 'record' : 'records';

render_header('Repair orders', 'orders');
page_heading(
    'Repair orders',
    'Every repair order grouped by service day. Search by customer, mobile phone, car plate, order number or mechanic.',
    $canOperate ? '<a class="btn btn-primary" href="/order_form.php">' . icon('plus', 17) . ' New repair order</a>' : ''
);
?>

<form class="filter-bar" action="/orders.php" method="get">
    <div class="form-field filter-search">
        <label for="order-search">Search records</label>
        <input id="order-search" type="search" name="q" value="<?= e($q) ?>" placeholder="Customer, mobile, car plate, order no., mechanic, complaint…">
    </div>
    <div class="form-field">
        <label for="order-status">Status</label>
        <select id="order-status" name="status">
            <option value="">All statuses</option>
            <?php foreach (order_statuses() as $key => $label): ?>
                <option value="<?= e($key) ?>"<?= $status === $key ? ' selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-field">
        <label for="order-from">From</label>
        <input id="order-from" type="date" name="from" value="<?= e($from) ?>">
    </div>
    <div class="form-field">
        <label for="order-to">To</label>
        <input id="order-to" type="date" name="to" value="<?= e($to) ?>">
    </div>
    <div class="filter-actions">
        <button class="btn btn-dark" type="submit"><?= icon('search', 16) ?> Filter</button>
        <?php if ($hasFilters): ?><a class="btn btn-ghost" href="/orders.php">Reset</a><?php endif; ?>
    </div>
    <div class="filter-actions" style="margin-left:auto;">
        <span class="muted small"><?= $recordCount ?> <?= $recordWord ?></span>
    </div>
</form>

<?php if ($recordCount > 0): ?>
    <section class="stats-grid" aria-label="Filtered totals">
        <div class="stat-card">
            <span class="stat-icon"><?= icon('wrench', 21) ?></span>
            <span class="stat-label">Repair orders</span>
            <span class="stat-value"><?= number_format($recordCount) ?></span>
            <span class="stat-hint"><?= count($grouped) ?> <?= count($grouped) === 1 ? 'service day' : 'service days' ?> shown</span>
        </div>
        <div class="stat-card tone-blue">
            <span class="stat-icon"><?= icon('receipt', 21) ?></span>
            <span class="stat-label">Total billed</span>
            <span class="stat-value"><?= money($billedTotal) ?></span>
            <span class="stat-hint">Excludes cancelled orders</span>
        </div>
        <div class="stat-card tone-green">
            <span class="stat-icon"><?= icon('banknote', 21) ?></span>
            <span class="stat-label">Collected</span>
            <span class="stat-value"><?= money($collectedTotal) ?></span>
            <span class="stat-hint">Payments recorded</span>
        </div>
        <div class="stat-card tone-red">
            <span class="stat-icon"><?= icon('alert', 21) ?></span>
            <span class="stat-label">Outstanding</span>
            <span class="stat-value"><?= money($outstandingTotal) ?></span>
            <span class="stat-hint">Still to collect</span>
        </div>
    </section>
<?php endif; ?>

<?php if (!$grouped): ?>
    <div class="card">
        <div class="empty-state empty-state-lg">
            <span class="empty-icon"><?= icon('calendar', 28) ?></span>
            <h2><?= $hasFilters ? 'No repair orders match these filters' : 'No repair orders yet' ?></h2>
            <p><?= $hasFilters ? 'Try a different date range, status or search term. Only records grouped by their service date are shown.' : 'Create your first repair order. Records are grouped by the service date so you can see each day’s work and totals.' ?></p>
            <div class="empty-actions">
                <?php if ($hasFilters): ?><a class="btn btn-secondary" href="/orders.php"><?= icon('close', 16) ?> Reset filters</a><?php endif; ?>
                <?php if ($canOperate): ?><a class="btn btn-primary" href="/order_form.php"><?= icon('plus', 17) ?> New repair order</a><?php endif; ?>
            </div>
        </div>
    </div>
<?php else: ?>
    <?php foreach ($grouped as $date => $dayOrders): ?>
        <?php
        $dayCount = count($dayOrders);
        $dayCancelled = 0;
        $dayBilled = 0.0;
        $dayCollected = 0.0;
        $dayOutstanding = 0.0;
        foreach ($dayOrders as $dayOrder) {
            if ($dayOrder['status'] === 'cancelled') {
                $dayCancelled++;
                continue;
            }
            $dayBilled += (float) $dayOrder['totals']['total'];
            $dayCollected += (float) $dayOrder['totals']['paid'];
            $dayOutstanding += (float) $dayOrder['totals']['balance'];
        }
        $ts = strtotime($date) ?: time();
        $relative = date_relative_label($date);
        ?>
        <section class="day-group" aria-label="Records for <?= e(date_heading($date)) ?>">
            <div class="day-card card">
                <div class="day-head">
                    <div class="day-date-block">
                        <span class="day-num"><?= e(date('d', $ts)) ?></span>
                        <span class="day-month"><?= e(localize_date_string(date('M', $ts))) ?></span>
                    </div>
                    <div class="day-info">
                        <div class="day-title">
                            <?= e(date_heading($date)) ?>
                            <?php if ($relative !== ''): ?><span class="pill today"><?= e($relative) ?></span><?php endif; ?>
                        </div>
                        <div class="day-sub">
                            <?= $dayCount ?> <?= $dayCount === 1 ? 'repair order' : 'repair orders' ?>
                            <?php if ($dayCancelled > 0): ?> · <?= $dayCancelled ?> cancelled<?php endif; ?>
                            <?php if ($dayCollected > 0): ?> · collected <?= money($dayCollected) ?><?php endif; ?>
                        </div>
                    </div>
                    <div class="day-totals">
                        <div class="day-total-value"><?= money($dayBilled) ?></div>
                        <div class="day-total-label"><?= $dayBilled <= 0.004 ? 'No billable orders' : ($dayOutstanding > 0.004 ? 'Billed · ' . money($dayOutstanding) . ' outstanding' : 'Billed · fully paid') ?></div>
                    </div>
                </div>
                <div class="card-body flush">
                    <div class="table-wrap">
                        <table class="data-table">
                            <thead>
                            <tr>
                                <th>Order / customer</th>
                                <th>Vehicle</th>
                                <th>Mechanic</th>
                                <th>Status</th>
                                <th class="th-right">Total</th>
                                <th class="th-right">Balance</th>
                                <th></th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($dayOrders as $order): ?>
                                <?php $totals = $order['totals']; ?>
                                <tr>
                                    <td>
                                        <div class="cell-main">
                                            <a class="mono" href="/order_view.php?id=<?= (int) $order['id'] ?>"><?= e($order['order_no']) ?></a>
                                        </div>
                                        <div class="cell-sub">
                                            <a href="/customer_view.php?id=<?= (int) $order['customer_id'] ?>"><?= data_text($order['customer_name']) ?></a>
                                            · <?= e($order['customer_phone']) ?>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="cell-main"><?= data_text(plate_text($order)) ?></div>
                                        <div class="cell-sub"><?= data_text(vehicle_name($order)) ?></div>
                                    </td>
                                    <td><?= $order['mechanic'] !== '' ? e($order['mechanic']) : '<span class="soft">Unassigned</span>' ?></td>
                                    <td><?= status_badge($order['status']) ?></td>
                                    <td class="td-right cell-numeric">
                                        <div class="cell-main"><?= money($totals['total']) ?></div>
                                        <div class="cell-sub"><?= (int) $order['item_count'] ?> <?= (int) $order['item_count'] === 1 ? 'item' : 'items' ?></div>
                                    </td>
                                    <td class="td-right cell-numeric">
                                        <?php if ($order['status'] === 'cancelled'): ?>
                                            <span class="soft">—</span>
                                        <?php elseif ($totals['balance'] > 0.004): ?>
                                            <span style="color: var(--red); font-weight: 650;"><?= money($totals['balance']) ?></span>
                                        <?php else: ?>
                                            <span class="badge badge-green">Paid</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="cell-actions">
                                            <a class="icon-btn" href="/order_view.php?id=<?= (int) $order['id'] ?>" aria-label="Open <?= e($order['order_no']) ?>" title="Open order"><?= icon('eye', 16) ?></a>
                                            <a class="icon-btn" href="/invoice.php?id=<?= (int) $order['id'] ?>" target="_blank" rel="noopener" aria-label="Print bill <?= e($order['order_no']) ?>" title="Print bill"><?= icon('printer', 16) ?></a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </section>
    <?php endforeach; ?>
<?php endif; ?>

<?php
render_footer();
