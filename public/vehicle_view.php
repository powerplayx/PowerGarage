<?php
declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';
require_tenant_user();

$garageId = tenant_garage_id();
$canOperate = can_manage_operations();
$canDeleteRecords = can_delete_records();
$id = request_id();
$vehicle = get_vehicle($id);
if (!$vehicle) {
    abort_not_found('Vehicle not found', 'This vehicle record no longer exists or may have been deleted.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (post_str('action') === 'delete') {
        if (!$canDeleteRecords) {
            deny_permission('Only the garage manager can delete vehicles.');
        }
        $stmt = db()->prepare('SELECT COUNT(*) FROM orders WHERE vehicle_id = ? AND garage_id = ?');
        $stmt->execute([$id, $garageId]);
        $orderCount = (int) $stmt->fetchColumn();
        if ($orderCount > 0) {
            flash('error', 'This vehicle cannot be deleted because repair orders are linked to it.');
            redirect('/vehicle_view.php?id=' . $id);
        }
        $stmt = db()->prepare('DELETE FROM vehicles WHERE id = ? AND garage_id = ?');
        $stmt->execute([$id, $garageId]);
        flash('success', 'Vehicle deleted.');
        redirect('/customer_view.php?id=' . (int) $vehicle['customer_id']);
    }
}

$customer = get_customer((int) $vehicle['customer_id']);
$orderSummary = fetch_order_summary(['vehicle_id' => $id]);
$orderCount = (int) $orderSummary['order_count'];
$orderPagination = pagination_state($orderCount, PG_LIST_PAGE_SIZE, request_id('order_page'));
$orders = [];
if ($orderCount > 0) {
    $orders = fetch_orders([
        'vehicle_id' => $id,
        'limit' => $orderPagination['per_page'],
        'offset' => $orderPagination['offset'],
    ]);
}
$totalBilled = (float) $orderSummary['billed_total'];
$outstanding = (float) $orderSummary['outstanding_total'];

$pageQuery = ['id' => $id];
if ($orderPagination['page'] > 1) {
    $pageQuery['order_page'] = $orderPagination['page'];
}

$canDelete = $orderCount === 0;
$actions = '';
if ($canOperate) {
    $actions .= '<a class="btn btn-primary" href="/order_form.php?vehicle_id=' . $id . '">' . icon('plus', 17) . ' New order for this vehicle</a>'
        . '<a class="btn btn-secondary" href="/vehicle_form.php?id=' . $id . '">' . icon('pencil', 16) . ' Edit</a>';
}
if ($canDelete && $canDeleteRecords) {
    $actions .= '<form method="post" action="/vehicle_view.php?id=' . $id . '" data-confirm="Delete this vehicle permanently?">'
        . csrf_field()
        . '<input type="hidden" name="action" value="delete">'
        . '<button class="btn btn-danger" type="submit">' . icon('trash', 16) . ' Delete</button>'
        . '</form>';
}

render_header(data_marker(plate_text($vehicle)), 'vehicles');
?>
<a class="back-link" href="/vehicles.php"><?= icon('arrow-left', 15) ?> All vehicles</a>
<?php page_heading(data_marker(plate_text($vehicle)), vehicle_name($vehicle) !== '' ? data_marker(vehicle_name($vehicle)) : 'Vehicle details', $actions); ?>

<div class="detail-meta mb-2" style="margin-top: -10px;">
    <span><?= icon('user', 14) ?><a href="/customer_view.php?id=<?= (int) $vehicle['customer_id'] ?>"><?= data_text($vehicle['customer_name']) ?></a></span>
    <span><?= icon('phone', 14) ?><?= e($vehicle['customer_phone']) ?></span>
    <?php if ($vehicle['plate_province'] !== ''): ?><span><?= icon('map-pin', 14) ?><?= e($vehicle['plate_province']) ?></span><?php endif; ?>
</div>

<div class="stats-grid stats-grid-3">
    <?= stat_card('Repair orders', number_format($orderCount), 'wrench', 'Service records for this vehicle', 'brand') ?>
    <?= stat_card('Total billed', money($totalBilled), 'receipt', 'Excludes cancelled orders', 'blue') ?>
    <?= stat_card('Outstanding', money($outstanding), 'banknote', 'Unpaid balance', 'red') ?>
</div>

<div class="grid grid-sidebar">
    <div>
        <div class="card">
            <div class="card-header"><div><h2>Vehicle details</h2></div></div>
            <div class="card-body">
                <dl class="definition-grid definition-grid-3">
                    <div><dt>Car plate</dt><dd class="strong"><?= data_text(plate_text($vehicle)) ?></dd></div>
                    <div><dt>Make</dt><dd><?= $vehicle['make'] !== '' ? e($vehicle['make']) : '—' ?></dd></div>
                    <div><dt>Model</dt><dd><?= $vehicle['model'] !== '' ? e($vehicle['model']) : '—' ?></dd></div>
                    <div><dt>Year</dt><dd><?= $vehicle['year'] ? e((string) $vehicle['year']) : '—' ?></dd></div>
                    <div><dt>Colour</dt><dd><?= $vehicle['color'] !== '' ? e($vehicle['color']) : '—' ?></dd></div>
                    <div><dt>Current mileage</dt><dd><?= $vehicle['mileage'] !== null ? number_format((int) $vehicle['mileage']) . ' km' : '—' ?></dd></div>
                    <div style="grid-column: 1 / -1;"><dt>VIN / chassis number</dt><dd class="mono"><?= $vehicle['vin'] !== '' ? e($vehicle['vin']) : '—' ?></dd></div>
                </dl>
                <?php if ($vehicle['notes']): ?>
                    <div class="job-note mt-2">
                        <h4>Vehicle notes</h4>
                        <p translate="no"><?= nl2br(e($vehicle['notes'])) ?></p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div>
                    <h2>Repair history</h2>
                    <p class="card-subtitle">All repair orders for this car, newest first</p>
                </div>
                <?php if ($canOperate): ?><a class="btn btn-sm" href="/order_form.php?vehicle_id=<?= $id ?>"><?= icon('plus', 15) ?> New order</a><?php endif; ?>
            </div>
            <div class="card-body flush">
                <div class="pagination-inset"><?php render_pagination($orderPagination, '/vehicle_view.php', $pageQuery, 'order_page'); ?></div>
                <?php if (!$orders): ?>
                    <div class="empty-state">
                        <span class="empty-icon"><?= icon('wrench', 26) ?></span>
                        <h3>No repair orders for this vehicle</h3>
                        <p>Create the first repair order to record maintenance, diagnosis, parts and labour.</p>
                    </div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="data-table">
                            <thead>
                            <tr>
                                <th>Service date</th>
                                <th>Order</th>
                                <th>Mechanic</th>
                                <th>Status</th>
                                <th class="th-right">Total</th>
                                <th class="th-right">Balance</th>
                                <th></th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($orders as $order): ?>
                                <?php $totals = $order['totals']; ?>
                                <tr>
                                    <td class="cell-numeric"><?= e(format_date($order['service_date'])) ?></td>
                                    <td><a class="mono" href="/order_view.php?id=<?= (int) $order['id'] ?>"><?= e($order['order_no']) ?></a></td>
                                    <td><?= $order['mechanic'] !== '' ? e($order['mechanic']) : '<span class="soft">Unassigned</span>' ?></td>
                                    <td><?= status_badge($order['status']) ?></td>
                                    <td class="td-right cell-numeric"><?= money($totals['total']) ?></td>
                                    <td class="td-right cell-numeric"><?= $totals['balance'] > 0.004 ? money($totals['balance']) : '<span class="badge badge-green">Paid</span>' ?></td>
                                    <td class="td-right"><a class="icon-btn" href="/order_view.php?id=<?= (int) $order['id'] ?>" aria-label="Open order"><?= icon('arrow-right', 16) ?></a></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
                <div class="pagination-inset"><?php render_pagination($orderPagination, '/vehicle_view.php', $pageQuery, 'order_page'); ?></div>
            </div>
        </div>
    </div>

    <aside class="order-aside">
        <div class="card">
            <div class="card-header"><div><h3>Owner</h3></div></div>
            <div class="card-body">
                <div class="mini-list">
                    <a class="mini-item" href="/customer_view.php?id=<?= (int) $vehicle['customer_id'] ?>">
                        <span class="avatar"><?= data_text(initials($vehicle['customer_name'])) ?></span>
                        <span class="mini-body">
                            <span class="mini-title"><?= data_text($vehicle['customer_name']) ?></span>
                            <span class="mini-sub"><?= e($vehicle['customer_phone']) ?></span>
                        </span>
                        <span class="mini-side"><?= icon('chevron-right', 16) ?></span>
                    </a>
                </div>
                <?php if ($customer && $customer['email'] !== ''): ?>
                    <div class="info-line mt-2"><?= icon('mail', 15) ?><span><?= e($customer['email']) ?></span></div>
                <?php endif; ?>
                <?php if ($customer && $customer['address']): ?>
                    <div class="info-line mt-1"><?= icon('map-pin', 15) ?><span><?= nl2br(e($customer['address'])) ?></span></div>
                <?php endif; ?>
                <div class="form-actions" style="margin-top: 16px; padding-top: 14px;">
                    <a class="btn btn-secondary btn-sm" href="/customer_view.php?id=<?= (int) $vehicle['customer_id'] ?>"><?= icon('users', 15) ?> Customer profile</a>
                </div>
            </div>
        </div>
    </aside>
</div>

<?php
render_footer();
