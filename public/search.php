<?php
declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';
require_tenant_user();

$q = query_str('q');
$customers = [];
$vehicles = [];
$orders = [];

if ($q !== '') {
    $customers = fetch_customers($q);
    $vehicles = fetch_vehicles($q);
    $orders = fetch_orders(['q' => $q]);
}
$totalResults = count($customers) + count($vehicles) + count($orders);

render_header('Search', 'search', ['search' => $q]);
?>

<section class="search-hero">
    <div>
        <h1>Search the workshop</h1>
        <p>Find a customer by name or mobile phone, a car by plate number, or a repair order by number, complaint or mechanic.</p>
    </div>
    <form class="search-form-lg" action="/search.php" method="get" role="search">
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="Try a name, mobile number, car plate or order number…" aria-label="Search records" autofocus>
        <button class="btn btn-primary" type="submit"><?= icon('search', 18) ?> Search</button>
    </form>
</section>

<?php if ($q === ''): ?>
    <div class="grid grid-3">
        <div class="card card-body">
            <span class="empty-icon" style="width:44px;height:44px;margin-bottom:12px;"><?= icon('user', 22) ?></span>
            <h3>Customer data</h3>
            <p class="muted small mt-1">Search names, mobile numbers, email addresses, addresses and customer notes. Open a result to see every vehicle and repair order.</p>
        </div>
        <div class="card card-body">
            <span class="empty-icon" style="width:44px;height:44px;margin-bottom:12px;"><?= icon('car', 22) ?></span>
            <h3>Car plate</h3>
            <p class="muted small mt-1">Search plate numbers with or without the province, plus make, model, year, VIN and owner details.</p>
        </div>
        <div class="card card-body">
            <span class="empty-icon" style="width:44px;height:44px;margin-bottom:12px;"><?= icon('wrench', 22) ?></span>
            <h3>Repair records</h3>
            <p class="muted small mt-1">Search order numbers, customer complaints, diagnosis notes, mechanics and workshop records.</p>
        </div>
    </div>
    <div class="card mt-3">
        <div class="empty-state">
            <span class="empty-icon"><?= icon('search', 28) ?></span>
            <h3>Start with a name, mobile number or car plate</h3>
            <p>Every repair order can be traced back to its customer and vehicle. Matching results are grouped into customers, vehicles and repair orders.</p>
        </div>
    </div>
<?php elseif ($totalResults === 0): ?>
    <div class="card">
        <div class="empty-state empty-state-lg">
            <span class="empty-icon"><?= icon('search', 28) ?></span>
            <h2>No records found for “<?= e($q) ?>”</h2>
            <p>Check the spelling, try part of the mobile number or car plate, or search by the customer’s name. You can also browse all customers and vehicles.</p>
            <div class="empty-actions">
                <a class="btn btn-secondary" href="/customers.php"><?= icon('users', 16) ?> Customers</a>
                <a class="btn btn-secondary" href="/vehicles.php"><?= icon('car', 16) ?> Vehicles</a>
                <a class="btn btn-secondary" href="/orders.php"><?= icon('wrench', 16) ?> Repair orders</a>
            </div>
        </div>
    </div>
<?php else: ?>
    <div class="search-summary">
        <span class="search-count"><strong><?= $totalResults ?></strong> <?= $totalResults === 1 ? 'result' : 'results' ?></span>
        <span>for “<strong><?= e($q) ?></strong>”</span>
        <span class="muted">·</span>
        <span><?= count($customers) ?> customers</span>
        <span class="muted">·</span>
        <span><?= count($vehicles) ?> vehicles</span>
        <span class="muted">·</span>
        <span><?= count($orders) ?> repair orders</span>
    </div>

    <?php if ($customers): ?>
        <section class="result-section">
            <h2><?= icon('users', 18) ?> Customers <span class="muted small">(<?= count($customers) ?>)</span></h2>
            <div class="card">
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                        <tr>
                            <th>Customer</th>
                            <th>Mobile phone</th>
                            <th>Email</th>
                            <th class="th-center">Vehicles</th>
                            <th class="th-center">Orders</th>
                            <th></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($customers as $customer): ?>
                            <tr>
                                <td>
                                    <div class="cell-main"><a href="/customer_view.php?id=<?= (int) $customer['id'] ?>"><?= data_text($customer['name']) ?></a></div>
                                    <div class="cell-sub"><?= e($customer['address'] ?: 'No address on file') ?></div>
                                </td>
                                <td class="cell-numeric"><?= e($customer['phone']) ?></td>
                                <td><?= $customer['email'] !== '' ? e($customer['email']) : '<span class="soft">—</span>' ?></td>
                                <td class="td-center"><?= (int) $customer['vehicle_count'] ?></td>
                                <td class="td-center"><?= (int) $customer['order_count'] ?></td>
                                <td class="td-right"><a class="icon-btn" href="/customer_view.php?id=<?= (int) $customer['id'] ?>" aria-label="Open customer"><?= icon('arrow-right', 16) ?></a></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($vehicles): ?>
        <section class="result-section">
            <h2><?= icon('car', 18) ?> Vehicles <span class="muted small">(<?= count($vehicles) ?>)</span></h2>
            <div class="card">
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                        <tr>
                            <th>Car plate</th>
                            <th>Vehicle</th>
                            <th>Owner</th>
                            <th>Last visit</th>
                            <th></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($vehicles as $vehicle): ?>
                            <tr>
                                <td><span class="plate-chip"><?= data_text(plate_text($vehicle)) ?></span></td>
                                <td>
                                    <div class="cell-main"><?= e(vehicle_name($vehicle) ?: 'Details not completed') ?></div>
                                    <div class="cell-sub"><?= e($vehicle['vin'] !== '' ? 'VIN ' . $vehicle['vin'] : 'No VIN on file') ?></div>
                                </td>
                                <td>
                                    <div class="cell-main"><a href="/customer_view.php?id=<?= (int) $vehicle['customer_id'] ?>"><?= data_text($vehicle['customer_name']) ?></a></div>
                                    <div class="cell-sub"><?= e($vehicle['customer_phone']) ?></div>
                                </td>
                                <td class="cell-numeric"><?= $vehicle['last_visit'] ? e(format_date($vehicle['last_visit'])) : '<span class="soft">No visits</span>' ?></td>
                                <td class="td-right"><a class="icon-btn" href="/vehicle_view.php?id=<?= (int) $vehicle['id'] ?>" aria-label="Open vehicle"><?= icon('arrow-right', 16) ?></a></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($orders): ?>
        <section class="result-section">
            <h2><?= icon('wrench', 18) ?> Repair orders <span class="muted small">(<?= count($orders) ?>)</span></h2>
            <div class="card">
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                        <tr>
                            <th>Service date</th>
                            <th>Order</th>
                            <th>Customer</th>
                            <th>Vehicle</th>
                            <th>Status</th>
                            <th class="th-right">Total</th>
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
                                    <div class="cell-main"><a href="/customer_view.php?id=<?= (int) $order['customer_id'] ?>"><?= data_text($order['customer_name']) ?></a></div>
                                    <div class="cell-sub"><?= e($order['customer_phone']) ?></div>
                                </td>
                                <td>
                                    <div class="cell-main"><?= data_text(plate_text($order)) ?></div>
                                    <div class="cell-sub"><?= data_text(vehicle_name($order)) ?></div>
                                </td>
                                <td><?= status_badge($order['status']) ?></td>
                                <td class="td-right cell-numeric"><?= money($totals['total']) ?></td>
                                <td class="td-right"><a class="icon-btn" href="/order_view.php?id=<?= (int) $order['id'] ?>" aria-label="Open repair order"><?= icon('arrow-right', 16) ?></a></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    <?php endif; ?>
<?php endif; ?>

<?php
render_footer();
