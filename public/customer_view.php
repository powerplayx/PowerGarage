<?php
declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';
require_tenant_user();

$garageId = tenant_garage_id();
$canOperate = can_manage_operations();
$canDeleteRecords = can_delete_records();
$id = request_id();
$customer = get_customer($id);
if (!$customer) {
    abort_not_found('Customer not found', 'This customer record no longer exists or may have been deleted.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (post_str('action') === 'delete') {
        if (!$canDeleteRecords) {
            deny_permission('Only the garage manager can delete customers.');
        }
        $stmt = db()->prepare('SELECT COUNT(*) FROM vehicles WHERE customer_id = ? AND garage_id = ?');
        $stmt->execute([$id, $garageId]);
        $vehicleCount = (int) $stmt->fetchColumn();
        $stmt = db()->prepare('SELECT COUNT(*) FROM orders WHERE customer_id = ? AND garage_id = ?');
        $stmt->execute([$id, $garageId]);
        $orderCount = (int) $stmt->fetchColumn();

        if ($vehicleCount > 0 || $orderCount > 0) {
            flash('error', 'This customer cannot be deleted because vehicles or repair orders are still linked to them.');
        } else {
            $stmt = db()->prepare('DELETE FROM customers WHERE id = ? AND garage_id = ?');
            $stmt->execute([$id, $garageId]);
            flash('success', 'Customer deleted.');
            redirect('/customers.php');
        }
        redirect('/customer_view.php?id=' . $id);
    }
}

$vehicleCount = count_vehicles('', $id);
$vehiclePagination = pagination_state($vehicleCount, PG_LIST_PAGE_SIZE, request_id('vehicle_page'));
$vehicles = fetch_vehicles('', $id, $vehiclePagination['per_page'], $vehiclePagination['offset']);

$orderSummary = fetch_order_summary(['customer_id' => $id]);
$orderCount = (int) $orderSummary['order_count'];
$orderPagination = pagination_state($orderCount, PG_LIST_PAGE_SIZE, request_id('order_page'));
$orders = [];
if ($orderCount > 0) {
    $orders = fetch_orders([
        'customer_id' => $id,
        'limit' => $orderPagination['per_page'],
        'offset' => $orderPagination['offset'],
    ]);
}
$totalBilled = (float) $orderSummary['billed_total'];
$outstanding = (float) $orderSummary['outstanding_total'];

$pageQuery = ['id' => $id];
if ($vehiclePagination['page'] > 1) {
    $pageQuery['vehicle_page'] = $vehiclePagination['page'];
}
if ($orderPagination['page'] > 1) {
    $pageQuery['order_page'] = $orderPagination['page'];
}

$canDelete = $vehicleCount === 0 && $orderCount === 0;
$actions = '';
if ($canOperate) {
    $actions .= '<a class="btn btn-primary" href="/order_form.php?customer_id=' . $id . '">' . icon('plus', 17) . ' New order for this customer</a>'
        . '<a class="btn btn-secondary" href="/customer_form.php?id=' . $id . '">' . icon('pencil', 16) . ' Edit</a>';
}
if ($canDelete && $canDeleteRecords) {
    $actions .= '<form method="post" action="/customer_view.php?id=' . $id . '" data-confirm="Delete this customer permanently?">'
        . csrf_field()
        . '<input type="hidden" name="action" value="delete">'
        . '<button class="btn btn-danger" type="submit">' . icon('trash', 16) . ' Delete</button>'
        . '</form>';
}

render_header(data_marker($customer['name']), 'customers');
?>
<a class="back-link" href="/customers.php"><?= icon('arrow-left', 15) ?> All customers</a>

<div class="profile-card">
    <div class="profile-main">
        <span class="profile-avatar"><?= data_text(initials($customer['name'])) ?></span>
        <div>
            <div class="profile-name"><?= data_text($customer['name']) ?></div>
            <div class="profile-contact">
                <span><?= icon('phone', 14) ?> <a href="tel:<?= e(preg_replace('/[^0-9+]/', '', (string) $customer['phone'])) ?>"><?= e($customer['phone']) ?></a></span>
                <?php if ($customer['email'] !== ''): ?>
                    <span><?= icon('mail', 14) ?> <a href="mailto:<?= e($customer['email']) ?>"><?= e($customer['email']) ?></a></span>
                <?php endif; ?>
                <span><?= icon('calendar', 14) ?> Customer since <?= e(format_date($customer['created_at'])) ?></span>
            </div>
        </div>
    </div>
    <div class="actions-row"><?= $actions ?></div>
</div>

<div class="stats-grid stats-grid-3">
    <?= stat_card('Vehicles', number_format($vehicleCount), 'car', 'Cars on file for this customer', 'blue') ?>
    <?= stat_card('Repair orders', number_format($orderCount), 'wrench', 'All service records', 'brand') ?>
    <?= stat_card('Outstanding balance', money($outstanding), 'receipt', 'Total billed: ' . money($totalBilled), 'red') ?>
</div>

<div class="grid grid-sidebar">
    <div>
        <div class="card">
            <div class="card-header">
                <div>
                    <h2>Vehicles</h2>
                    <p class="card-subtitle"><?= number_format($vehicleCount) ?> <?= $vehicleCount === 1 ? 'vehicle' : 'vehicles' ?> registered to this customer</p>
                </div>
                <?php if ($canOperate): ?><a class="btn btn-sm" href="/vehicle_form.php?customer_id=<?= $id ?>"><?= icon('plus', 15) ?> Add vehicle</a><?php endif; ?>
            </div>
            <div class="card-body">
                <?php render_pagination($vehiclePagination, '/customer_view.php', $pageQuery, 'vehicle_page'); ?>
                <?php if (!$vehicles): ?>
                    <div class="empty-state">
                        <span class="empty-icon"><?= icon('car', 26) ?></span>
                        <h3>No vehicles yet</h3>
                        <p>Add the customer’s car with its plate number before opening a repair order.</p>
                        <div class="empty-actions"><?php if ($canOperate): ?><a class="btn btn-primary btn-sm" href="/vehicle_form.php?customer_id=<?= $id ?>"><?= icon('plus', 15) ?> Add vehicle</a><?php endif; ?></div>
                    </div>
                <?php else: ?>
                    <div class="vehicle-grid">
                        <?php foreach ($vehicles as $vehicle): ?>
                            <a class="vehicle-card" href="/vehicle_view.php?id=<?= (int) $vehicle['id'] ?>">
                                <span class="plate"><?= data_text(plate_text($vehicle)) ?></span>
                                <span class="vehicle-name"><?= e(vehicle_name($vehicle) ?: 'Vehicle details not completed') ?></span>
                                <span class="vehicle-meta">
                                    <?php if ($vehicle['color']): ?><span>Colour: <?= e($vehicle['color']) ?></span><?php endif; ?>
                                    <?php if ($vehicle['mileage'] !== null): ?><span><?= number_format((int) $vehicle['mileage']) ?> km</span><?php endif; ?>
                                    <span><?= (int) $vehicle['order_count'] ?> <?= (int) $vehicle['order_count'] === 1 ? 'order' : 'orders' ?></span>
                                </span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php render_pagination($vehiclePagination, '/customer_view.php', $pageQuery, 'vehicle_page'); ?>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div>
                    <h2>Repair history</h2>
                    <p class="card-subtitle">Every repair order for this customer, newest first</p>
                </div>
                <?php if ($canOperate): ?><a class="btn btn-sm" href="/order_form.php?customer_id=<?= $id ?>"><?= icon('plus', 15) ?> New order</a><?php endif; ?>
            </div>
            <div class="card-body flush">
                <div class="pagination-inset"><?php render_pagination($orderPagination, '/customer_view.php', $pageQuery, 'order_page'); ?></div>
                <?php if (!$orders): ?>
                    <div class="empty-state">
                        <span class="empty-icon"><?= icon('wrench', 26) ?></span>
                        <h3>No repair orders yet</h3>
                        <p><?= $vehicles ? 'Create a repair order to record maintenance, parts and labour for this customer.' : 'Add a vehicle first, then create the first repair order.' ?></p>
                        <?php if (!$vehicles): ?>
                            <div class="empty-actions">
                                <a class="btn btn-primary btn-sm" href="/vehicle_form.php?customer_id=<?= $id ?>"><?= icon('car', 15) ?> Add vehicle</a>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="data-table">
                            <thead>
                            <tr>
                                <th>Service date</th>
                                <th>Order</th>
                                <th>Vehicle</th>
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
                                    <td>
                                        <div class="cell-main"><?= data_text(plate_text($order)) ?></div>
                                        <div class="cell-sub"><?= data_text(vehicle_name($order)) ?></div>
                                    </td>
                                    <td><?= status_badge($order['status']) ?></td>
                                    <td class="td-right cell-numeric"><?= money($totals['total']) ?></td>
                                    <td class="td-right cell-numeric"><?= $totals['balance'] > 0.004 ? '<span style="color: var(--red); font-weight: 600;">' . money($totals['balance']) . '</span>' : '<span class="badge badge-green">Paid</span>' ?></td>
                                    <td class="td-right"><a class="icon-btn" href="/order_view.php?id=<?= (int) $order['id'] ?>" aria-label="Open order"><?= icon('arrow-right', 16) ?></a></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
                <div class="pagination-inset"><?php render_pagination($orderPagination, '/customer_view.php', $pageQuery, 'order_page'); ?></div>
            </div>
        </div>
    </div>

    <aside class="order-aside">
        <div class="card">
            <div class="card-header"><div><h3>Contact & notes</h3></div></div>
            <div class="card-body">
                <div class="job-notes">
                    <div>
                        <h4>Mobile phone</h4>
                        <p><?= e($customer['phone']) ?></p>
                    </div>
                    <div>
                        <h4>Email</h4>
                        <p><?= $customer['email'] !== '' ? e($customer['email']) : 'Not provided' ?></p>
                    </div>
                    <div>
                        <h4>Address</h4>
                        <p translate="no"><?= $customer['address'] ? nl2br(e($customer['address'])) : 'Not provided' ?></p>
                    </div>
                    <?php if ($customer['notes']): ?>
                        <div>
                            <h4>Notes</h4>
                            <p translate="no"><?= nl2br(e($customer['notes'])) ?></p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </aside>
</div>

<?php
render_footer();
