<?php
declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';
require_tenant_user();

$canOperate = can_manage_operations();
$q = query_str('q');
$customerCount = count_customers($q);
$pagination = pagination_state($customerCount, PG_LIST_PAGE_SIZE, request_id('page'));
$customers = fetch_customers($q, $pagination['per_page'], $pagination['offset']);
$customerQuery = ['q' => $q];

$actions = $canOperate ? '<a class="btn btn-primary" href="/customer_form.php">' . icon('plus', 17) . ' Add customer</a>' : '';
$subtitle = $q !== ''
    ? 'Showing customers matching “' . $q . '”. Search covers names, mobile numbers, email and address.'
    : 'Keep customer details and mobile numbers in one place. Open a customer to see their vehicles and repair history.';

render_header('Customers', 'customers');
page_heading('Customers', $subtitle, $actions);
?>

<form class="filter-bar" action="/customers.php" method="get">
    <div class="form-field filter-search">
        <label for="customer-search">Search customer data</label>
        <input id="customer-search" type="search" name="q" value="<?= e($q) ?>" placeholder="Name, mobile phone, email or address…">
    </div>
    <div class="filter-actions">
        <button class="btn btn-dark" type="submit"><?= icon('search', 16) ?> Search</button>
        <?php if ($q !== ''): ?>
            <a class="btn btn-ghost" href="/customers.php">Clear</a>
        <?php endif; ?>
    </div>
    <div class="filter-actions" style="margin-left:auto;">
        <span class="muted small"><?= number_format($customerCount) ?> <?= $customerCount === 1 ? 'customer' : 'customers' ?></span>
    </div>
</form>

<?php render_pagination($pagination, '/customers.php', $customerQuery); ?>

<div class="card">
    <?php if (!$customers): ?>
        <div class="empty-state">
            <span class="empty-icon"><?= icon('users', 26) ?></span>
            <h3><?= $q !== '' ? 'No customers match your search' : 'No customers yet' ?></h3>
            <p><?= $q !== '' ? 'Try a different name, mobile number, email or clear the search to see all customers.' : 'Add your first customer, then create a vehicle and repair order for them.' ?></p>
            <div class="empty-actions">
                <?php if ($q !== ''): ?>
                    <a class="btn btn-secondary btn-sm" href="/customers.php"><?= icon('close', 15) ?> Clear search</a>
                <?php endif; ?>
                <?php if ($canOperate): ?><a class="btn btn-primary btn-sm" href="/customer_form.php"><?= icon('plus', 15) ?> Add customer</a><?php endif; ?>
            </div>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                <tr>
                    <th>Customer</th>
                    <th>Mobile phone</th>
                    <th>Email</th>
                    <th class="th-center">Vehicles</th>
                    <th class="th-center">Orders</th>
                    <th>Last visit</th>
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
                        <td class="cell-numeric"><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', (string) $customer['phone'])) ?>"><?= e($customer['phone']) ?></a></td>
                        <td><?= $customer['email'] !== '' ? e($customer['email']) : '<span class="soft">—</span>' ?></td>
                        <td class="td-center"><?= (int) $customer['vehicle_count'] ?></td>
                        <td class="td-center"><?= (int) $customer['order_count'] ?></td>
                        <td class="cell-numeric"><?= $customer['last_visit'] ? e(format_date($customer['last_visit'])) : '<span class="soft">No visits yet</span>' ?></td>
                        <td>
                            <div class="cell-actions">
                                <a class="icon-btn" href="/customer_view.php?id=<?= (int) $customer['id'] ?>" aria-label="View <?= data_text($customer['name']) ?>" title="Open customer"><?= icon('eye', 16) ?></a>
                                <?php if ($canOperate): ?><a class="icon-btn" href="/customer_form.php?id=<?= (int) $customer['id'] ?>" aria-label="Edit <?= data_text($customer['name']) ?>" title="Edit customer"><?= icon('pencil', 16) ?></a><?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php render_pagination($pagination, '/customers.php', $customerQuery); ?>

<?php
render_footer();
