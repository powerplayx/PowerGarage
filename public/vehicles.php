<?php
declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';
require_tenant_user();

$canOperate = can_manage_operations();
$q = query_str('q');
$vehicleCount = count_vehicles($q);
$pagination = pagination_state($vehicleCount, PG_LIST_PAGE_SIZE, request_id('page'));
$vehicles = fetch_vehicles($q, 0, $pagination['per_page'], $pagination['offset']);
$vehicleQuery = ['q' => $q];

$actions = $canOperate ? '<a class="btn btn-primary" href="/vehicle_form.php">' . icon('plus', 17) . ' Add vehicle</a>' : '';
$subtitle = $q !== ''
    ? 'Showing vehicles matching “' . $q . '”. Search covers car plate, province, make, model, VIN and owner.'
    : 'Every vehicle registered to a customer, searchable by car plate. Open a vehicle to see its full repair history.';

render_header('Vehicles', 'vehicles');
page_heading('Vehicles', $subtitle, $actions);
?>

<form class="filter-bar" action="/vehicles.php" method="get">
    <div class="form-field filter-search">
        <label for="vehicle-search">Search by car plate or vehicle data</label>
        <input id="vehicle-search" type="search" name="q" value="<?= e($q) ?>" placeholder="Car plate, province, make, model, VIN or owner…">
    </div>
    <div class="filter-actions">
        <button class="btn btn-dark" type="submit"><?= icon('search', 16) ?> Search</button>
        <?php if ($q !== ''): ?>
            <a class="btn btn-ghost" href="/vehicles.php">Clear</a>
        <?php endif; ?>
    </div>
    <div class="filter-actions" style="margin-left:auto;">
        <span class="muted small"><?= number_format($vehicleCount) ?> <?= $vehicleCount === 1 ? 'vehicle' : 'vehicles' ?></span>
    </div>
</form>

<?php render_pagination($pagination, '/vehicles.php', $vehicleQuery); ?>

<div class="card">
    <?php if (!$vehicles): ?>
        <div class="empty-state">
            <span class="empty-icon"><?= icon('car', 26) ?></span>
            <h3><?= $q !== '' ? 'No vehicles match your search' : 'No vehicles yet' ?></h3>
            <p><?= $q !== '' ? 'Check the car plate spelling or search by the owner’s name or mobile number.' : 'Add a customer first, then register their vehicle with the car plate number.' ?></p>
            <div class="empty-actions">
                <?php if ($q !== ''): ?>
                    <a class="btn btn-secondary btn-sm" href="/vehicles.php"><?= icon('close', 15) ?> Clear search</a>
                <?php endif; ?>
                <?php if ($canOperate): ?><a class="btn btn-primary btn-sm" href="/vehicle_form.php"><?= icon('plus', 15) ?> Add vehicle</a><?php endif; ?>
            </div>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                <tr>
                    <th>Car plate</th>
                    <th>Vehicle</th>
                    <th>Owner</th>
                    <th>Last visit</th>
                    <th class="th-center">Orders</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($vehicles as $vehicle): ?>
                    <tr>
                        <td>
                            <div class="cell-main"><span class="plate-chip"><?= data_text(plate_text($vehicle)) ?></span></div>
                            <div class="cell-sub"><?= $vehicle['vin'] !== '' ? 'VIN ' . e($vehicle['vin']) : 'No VIN on file' ?></div>
                        </td>
                        <td>
                            <div class="cell-main"><a href="/vehicle_view.php?id=<?= (int) $vehicle['id'] ?>"><?= e(vehicle_name($vehicle) ?: 'Details not completed') ?></a></div>
                            <div class="cell-sub">
                                <?= $vehicle['color'] !== '' ? e($vehicle['color']) . ' · ' : '' ?>
                                <?= $vehicle['mileage'] !== null ? number_format((int) $vehicle['mileage']) . ' km' : 'Mileage not recorded' ?>
                            </div>
                        </td>
                        <td>
                            <div class="cell-main"><a href="/customer_view.php?id=<?= (int) $vehicle['customer_id'] ?>"><?= data_text($vehicle['customer_name']) ?></a></div>
                            <div class="cell-sub"><?= e($vehicle['customer_phone']) ?></div>
                        </td>
                        <td class="cell-numeric"><?= $vehicle['last_visit'] ? e(format_date($vehicle['last_visit'])) : '<span class="soft">No visits yet</span>' ?></td>
                        <td class="td-center"><?= (int) $vehicle['order_count'] ?></td>
                        <td>
                            <div class="cell-actions">
                                <a class="icon-btn" href="/vehicle_view.php?id=<?= (int) $vehicle['id'] ?>" aria-label="View vehicle" title="Open vehicle"><?= icon('eye', 16) ?></a>
                                <?php if ($canOperate): ?><a class="icon-btn" href="/vehicle_form.php?id=<?= (int) $vehicle['id'] ?>" aria-label="Edit vehicle" title="Edit vehicle"><?= icon('pencil', 16) ?></a><?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php render_pagination($pagination, '/vehicles.php', $vehicleQuery); ?>

<?php
render_footer();
