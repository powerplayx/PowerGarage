<?php
declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';
require_tenant_user();

$currentUser = current_user();
$garageId = tenant_garage_id();
$defaultPaper = strtoupper(setting('default_paper', 'A4'));
if (!in_array($defaultPaper, ['A4', 'A5', 'B4'], true)) {
    $defaultPaper = 'A4';
}
$canManageOrder = can_manage_operations();
$canManagePayments = can_manage_payments();
$canDeleteRecords = can_delete_records();
$canUpdateWork = can_update_job();
$id = request_id();
$order = get_order($id);
if (!$order) {
    abort_not_found('Repair order not found', 'This repair order no longer exists or may have been deleted.');
}

$items = get_order_items($id);
$payments = get_order_payments($id);
$totals = order_full_totals($order, $items, $payments);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = post_str('action');

    if ($action === 'update_status') {
        $newStatus = post_str('status');
        if (!array_key_exists($newStatus, order_statuses())) {
            flash('error', 'Choose a valid job status.');
        } else {
            $stmt = db()->prepare('UPDATE orders SET status = ? WHERE id = ? AND garage_id = ?');
            $stmt->execute([$newStatus, $id, $garageId]);
            flash('success', 'Job status changed to ' . order_statuses()[$newStatus] . '.');
        }
        redirect('/order_view.php?id=' . $id);
    }

    if ($action === 'update_work_notes') {
        if (!$canUpdateWork) {
            deny_permission('You cannot update work notes.');
        }
        $diagnosis = clean_text(post_str('diagnosis'), 5000);
        $mechanic = clean_text(post_str('mechanic'), 100);
        $stmt = db()->prepare('UPDATE orders SET diagnosis = ?, mechanic = ? WHERE id = ? AND garage_id = ?');
        $stmt->execute([$diagnosis !== '' ? $diagnosis : null, $mechanic, $id, $garageId]);
        flash('success', 'Work notes updated.');
        redirect('/order_view.php?id=' . $id);
    }

    if ($action === 'add_payment') {
        if (!$canManagePayments) {
            deny_permission('Only the garage manager can record payments.');
        }
        $paidAt = post_str('paid_at');
        $amount = parse_number(post_str('amount'));
        $method = post_str('method');
        $reference = clean_text(post_str('reference'), 100);
        $note = clean_text(post_str('note'), 255);
        $paymentErrors = [];

        if ($order['status'] === 'cancelled') {
            $paymentErrors[] = 'Payments cannot be recorded for a cancelled repair order.';
        }
        if ($paidAt === '' || !valid_date($paidAt)) {
            $paymentErrors[] = 'Choose a valid payment date.';
        } elseif ($paidAt > date('Y-m-d')) {
            $paymentErrors[] = 'The payment date cannot be in the future.';
        }
        if ($amount === null || $amount <= 0) {
            $paymentErrors[] = 'Enter a payment amount greater than zero.';
        } elseif ($totals['total'] <= 0.004) {
            $paymentErrors[] = 'This repair order has no charge to pay.';
        } elseif ($totals['balance'] <= 0.004) {
            $paymentErrors[] = 'This repair order is already paid in full.';
        } elseif ($amount > $totals['balance'] + 0.004) {
            $paymentErrors[] = 'The amount is more than the remaining balance of ' . money($totals['balance']) . '.';
        }
        if (!array_key_exists($method, payment_methods())) {
            $paymentErrors[] = 'Choose a payment method.';
        }

        if ($paymentErrors) {
            foreach ($paymentErrors as $paymentError) {
                flash('error', $paymentError);
            }
        } else {
            $stmt = db()->prepare(
                'INSERT INTO payments (order_id, paid_at, amount, method, reference, note) VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $id,
                $paidAt,
                round((float) $amount, 2),
                $method,
                $reference,
                $note,
            ]);
            flash('success', 'Payment of ' . money((float) $amount) . ' recorded.');
        }
        redirect('/order_view.php?id=' . $id);
    }

    if ($action === 'delete_payment') {
        if (!$canManagePayments) {
            deny_permission('Only the garage manager can remove payments.');
        }
        $paymentId = (int) post_str('payment_id');
        $stmt = db()->prepare('DELETE FROM payments WHERE id = ? AND order_id = ?');
        $stmt->execute([$paymentId, $id]);
        if ($stmt->rowCount() > 0) {
            flash('success', 'Payment removed.');
        } else {
            flash('error', 'Payment not found.');
        }
        redirect('/order_view.php?id=' . $id);
    }

    if ($action === 'delete_order') {
        if (!$canDeleteRecords) {
            deny_permission('Only the garage manager can delete repair orders.');
        }
        if (count($payments) > 0) {
            flash('error', 'This repair order has payments recorded. Cancel it instead of deleting it.');
            redirect('/order_view.php?id=' . $id);
        }
        $stmt = db()->prepare('DELETE FROM orders WHERE id = ? AND garage_id = ?');
        $stmt->execute([$id, $garageId]);
        flash('success', 'Repair order ' . $order['order_no'] . ' deleted.');
        redirect('/orders.php');
    }

    flash('error', 'Unknown action.');
    redirect('/order_view.php?id=' . $id);
}

$paymentBadge = '';
if ($order['status'] === 'cancelled') {
    $paymentBadge = '';
} elseif ($totals['total'] <= 0.004) {
    $paymentBadge = '<span class="badge badge-neutral">No charge</span>';
} elseif ($totals['balance'] <= 0.004) {
    $paymentBadge = '<span class="badge badge-green">' . icon('check', 12) . ' Paid</span>';
} elseif ($totals['paid'] > 0.004) {
    $paymentBadge = '<span class="badge badge-amber">Partially paid</span>';
} else {
    $paymentBadge = '<span class="badge badge-red">Unpaid</span>';
}

$progress = $totals['total'] > 0.004 ? min(100, max(0, ($totals['paid'] / $totals['total']) * 100)) : 0;
$canDeleteOrder = count($payments) === 0 && $canDeleteRecords;

render_header('Repair order ' . $order['order_no'], 'orders');
?>
<a class="back-link" href="/orders.php"><?= icon('arrow-left', 15) ?> All repair orders</a>

<div class="detail-top">
    <div>
        <div class="detail-title-row">
            <h1 class="mono"><?= e($order['order_no']) ?></h1>
            <?= status_badge($order['status']) ?>
            <?= $paymentBadge ?>
            <?php if (date_relative_label($order['service_date']) !== ''): ?><span class="pill today"><?= e(date_relative_label($order['service_date'])) ?></span><?php endif; ?>
        </div>
        <div class="detail-meta">
            <span><?= icon('calendar', 14) ?><?= e(format_date($order['service_date'], 'l, j F Y')) ?></span>
            <span><?= icon('user', 14) ?><a href="/customer_view.php?id=<?= (int) $order['customer_id'] ?>"><?= data_text($order['customer_name']) ?></a></span>
            <span><?= icon('car', 14) ?><a href="/vehicle_view.php?id=<?= (int) $order['vehicle_id'] ?>"><?= data_text(plate_text($order)) ?></a></span>
            <span><?= icon('wrench', 14) ?><?= $order['mechanic'] !== '' ? e($order['mechanic']) : 'Unassigned mechanic' ?></span>
        </div>
    </div>
    <div class="actions-row">
        <?php if ($canManageOrder): ?><a class="btn btn-secondary" href="/order_form.php?id=<?= $id ?>"><?= icon('pencil', 16) ?> Edit order</a><?php endif; ?>
        <?php if ($canDeleteOrder): ?>
            <form method="post" action="/order_view.php?id=<?= $id ?>" data-confirm="Delete repair order <?= e($order['order_no']) ?> and all of its line items? This cannot be undone.">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete_order">
                <button class="btn btn-danger" type="submit"><?= icon('trash', 16) ?> Delete</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="order-summary-grid">
    <div class="order-main">
        <div class="grid grid-2">
            <div class="card">
                <div class="card-header">
                    <div><h3>Customer</h3></div>
                    <a class="btn btn-sm btn-ghost" href="/customer_view.php?id=<?= (int) $order['customer_id'] ?>">Profile <?= icon('arrow-right', 14) ?></a>
                </div>
                <div class="card-body">
                    <div class="info-line"><?= icon('user', 16) ?><strong><?= data_text($order['customer_name']) ?></strong></div>
                    <div class="info-line"><?= icon('phone', 16) ?><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', (string) $order['customer_phone'])) ?>"><?= e($order['customer_phone']) ?></a></div>
                    <?php if ($order['customer_email'] !== ''): ?><div class="info-line"><?= icon('mail', 16) ?><span><?= e($order['customer_email']) ?></span></div><?php endif; ?>
                    <?php if ($order['customer_address']): ?><div class="info-line"><?= icon('map-pin', 16) ?><span><?= nl2br(e($order['customer_address'])) ?></span></div><?php endif; ?>
                </div>
            </div>
            <div class="card">
                <div class="card-header">
                    <div><h3>Vehicle</h3></div>
                    <a class="btn btn-sm btn-ghost" href="/vehicle_view.php?id=<?= (int) $order['vehicle_id'] ?>">History <?= icon('arrow-right', 14) ?></a>
                </div>
                <div class="card-body">
                    <div class="info-line"><?= icon('car', 16) ?><strong><?= data_text(plate_text($order)) ?></strong></div>
                    <?php if (vehicle_name($order) !== ''): ?><div class="info-line"><?= icon('wrench', 16) ?><span><?= data_text(vehicle_name($order)) ?></span></div><?php endif; ?>
                    <?php if (!empty($order['vin'])): ?><div class="info-line"><?= icon('file', 16) ?><span class="mono"><?= e($order['vin']) ?></span></div><?php endif; ?>
                    <div class="info-line"><?= icon('gauge', 16) ?><span><?= $order['mileage_in'] !== null ? number_format((int) $order['mileage_in']) . ' km on arrival' : 'Mileage in not recorded' ?></span></div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><div><h3>Job details</h3></div></div>
            <div class="card-body">
                <div class="job-notes">
                    <div class="job-note">
                        <h4>Customer complaint / requested work</h4>
                        <p translate="no"><?= $order['complaint'] ? nl2br(e($order['complaint'])) : '<span class="soft">No complaint recorded.</span>' ?></p>
                    </div>
                    <div class="job-note">
                        <h4>Diagnosis / work performed</h4>
                        <p translate="no"><?= $order['diagnosis'] ? nl2br(e($order['diagnosis'])) : '<span class="soft">No diagnosis recorded yet.</span>' ?></p>
                    </div>
                    <?php if ($order['notes']): ?>
                        <div class="job-note">
                            <h4>Internal notes</h4>
                            <p translate="no"><?= nl2br(e($order['notes'])) ?></p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <?php if ($canUpdateWork && !$canManageOrder): ?>
            <div class="card">
                <div class="card-header">
                    <div>
                        <h3>Update work notes</h3>
                        <p class="card-subtitle">Record the diagnosis and the assigned mechanic for this job.</p>
                    </div>
                </div>
                <div class="card-body">
                    <form method="post" action="/order_view.php?id=<?= $id ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="update_work_notes">
                        <div class="form-grid">
                            <div class="form-field full">
                                <label for="labor_mechanic">Mechanic <span class="optional">optional</span></label>
                                <input id="labor_mechanic" name="mechanic" type="text" maxlength="100" value="<?= e($order['mechanic']) ?>" placeholder="Assigned mechanic">
                            </div>
                            <div class="form-field full">
                                <label for="labor_diagnosis">Diagnosis / work performed</label>
                                <textarea id="labor_diagnosis" name="diagnosis" rows="4" maxlength="5000" placeholder="What was found and what work was done?"><?= e((string) $order['diagnosis']) ?></textarea>
                            </div>
                        </div>
                        <div class="form-actions">
                            <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Save work notes</button>
                        </div>
                    </form>
                </div>
            </div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header">
                <div>
                    <h3>Parts &amp; labour</h3>
                    <p class="card-subtitle"><?= count($items) ?> <?= count($items) === 1 ? 'line item' : 'line items' ?> on this repair order</p>
                </div>
                <?php if ($canManageOrder): ?><a class="btn btn-sm" href="/order_form.php?id=<?= $id ?>"><?= icon('pencil', 15) ?> Edit items</a><?php endif; ?>
            </div>
            <div class="card-body flush">
                <?php if (!$items): ?>
                    <div class="empty-state">
                        <span class="empty-icon"><?= icon('receipt', 26) ?></span>
                        <h3>No parts or labour added yet</h3>
                        <p>Add the parts used and labour performed so the customer bill has a full breakdown.</p>
                        <div class="empty-actions"><?php if ($canManageOrder): ?><a class="btn btn-primary btn-sm" href="/order_form.php?id=<?= $id ?>"><?= icon('plus', 15) ?> Add items</a><?php endif; ?></div>
                    </div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="data-table">
                            <thead>
                            <tr>
                                <th>Type</th>
                                <th>Description</th>
                                <th class="th-right">Qty</th>
                                <th class="th-right">Unit price</th>
                                <th class="th-right">Amount</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($items as $item): ?>
                                <?php $lineTotal = (float) $item['quantity'] * (float) $item['unit_price']; ?>
                                <tr>
                                    <td><span class="badge badge-type <?= e($item['item_type']) ?>"><?= e(item_type_label($item['item_type'])) ?></span></td>
                                    <td class="cell-main" translate="no"><?= e($item['description']) ?></td>
                                    <td class="td-right cell-numeric"><?= e(format_qty((float) $item['quantity'])) ?></td>
                                    <td class="td-right cell-numeric"><?= money((float) $item['unit_price']) ?></td>
                                    <td class="td-right cell-numeric cell-main"><?= money($lineTotal) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <aside class="order-aside">
        <div class="print-panel">
            <div class="print-panel-title"><?= icon('printer', 14) ?> Customer bill</div>
            <a class="btn<?= $defaultPaper === 'A4' ? ' btn-light' : '' ?>" href="/invoice.php?id=<?= $id ?>&paper=A4" target="_blank" rel="noopener"><?= icon('file', 16) ?> A4</a>
            <a class="btn<?= $defaultPaper === 'A5' ? ' btn-light' : '' ?>" href="/invoice.php?id=<?= $id ?>&paper=A5" target="_blank" rel="noopener"><?= icon('file', 16) ?> A5</a>
            <a class="btn<?= $defaultPaper === 'B4' ? ' btn-light' : '' ?>" href="/invoice.php?id=<?= $id ?>&paper=B4" target="_blank" rel="noopener"><?= icon('file', 16) ?> B4</a>
            <div class="small" style="width:100%; color:#aebed2;">A4: 210 × 297 mm · A5: 148 × 210 mm · B4: 257 × 364 mm</div>
        </div>

        <div class="card totals-panel">
            <div class="card-header" style="padding: 0 0 10px;">
                <div><h3>Bill summary</h3></div>
                <span class="badge badge-neutral">Amounts in <?= e(currency_symbol()) ?></span>
            </div>
            <div class="totals-row"><span>Subtotal</span><strong><?= money($totals['subtotal']) ?></strong></div>
            <div class="totals-row discount"><span>Discount</span><strong>-<?= money($totals['discount']) ?></strong></div>
            <div class="totals-row"><span>VAT (<?= e(format_qty($totals['tax_rate'])) ?>%)</span><strong><?= money($totals['tax']) ?></strong></div>
            <div class="totals-divider"></div>
            <div class="totals-row grand"><span>Total</span><strong><?= money($totals['total']) ?></strong></div>
            <div class="totals-divider"></div>
            <div class="totals-row"><span>Paid</span><strong><?= money($totals['paid']) ?></strong></div>
            <div class="totals-row balance<?= $totals['balance'] <= 0.004 ? ' is-zero' : '' ?>">
                <span><?= $totals['balance'] <= 0.004 ? 'Settled' : 'Balance due' ?></span>
                <strong><?= money($totals['balance']) ?></strong>
            </div>
            <?php if ($totals['total'] > 0.004): ?>
                <div class="progress-pay" title="<?= e(number_format($progress, 0)) ?>% paid"><span style="width: <?= e(number_format($progress, 1, '.', '')) ?>%;"></span></div>
            <?php endif; ?>
        </div>

        <div class="payment-box">
            <h3>Payments</h3>
            <?php if ($order['status'] === 'cancelled'): ?>
                <p class="hint">This repair order is cancelled. Payments are disabled.</p>
            <?php elseif ($totals['total'] <= 0.004): ?>
                <p class="hint">There is no charge on this repair order yet. Add parts or labour first.</p>
            <?php elseif ($totals['balance'] > 0.004): ?>
                <p class="hint">Balance due: <strong><?= money($totals['balance']) ?></strong>.</p>
                <?php if ($canManagePayments): ?>
                <p class="hint">Record full or partial payments as they are received.</p>
                <form method="post" action="/order_view.php?id=<?= $id ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="add_payment">
                    <div class="form-field">
                        <label for="payment_amount">Amount (<?= e(currency_symbol()) ?>) <span class="required">*</span></label>
                        <input id="payment_amount" name="amount" type="number" value="<?= e(money_input($totals['balance'])) ?>" min="0.01" max="<?= e(money_input($totals['balance'])) ?>" step="0.01" required>
                    </div>
                    <div class="form-field">
                        <label for="payment_date">Payment date <span class="required">*</span></label>
                        <input id="payment_date" name="paid_at" type="date" value="<?= e(date('Y-m-d')) ?>" max="<?= e(date('Y-m-d')) ?>" required>
                    </div>
                    <div class="form-field">
                        <label for="payment_method">Method <span class="required">*</span></label>
                        <select id="payment_method" name="method" required>
                            <?php foreach (payment_methods() as $methodKey => $methodLabel): ?>
                                <option value="<?= e($methodKey) ?>"><?= e($methodLabel) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="payment_reference">Reference <span class="optional">optional</span></label>
                        <input id="payment_reference" name="reference" type="text" maxlength="100" placeholder="Transfer / receipt reference">
                    </div>
                    <div class="form-field">
                        <label for="payment_note">Note <span class="optional">optional</span></label>
                        <input id="payment_note" name="note" type="text" maxlength="255" placeholder="e.g. Deposit at drop-off">
                    </div>
                    <button class="btn btn-primary btn-block" type="submit"><?= icon('banknote', 16) ?> Record payment</button>
                </form>
                <?php else: ?>
                    <p class="form-hint">Only the garage manager can record payments for this garage.</p>
                <?php endif; ?>
            <?php else: ?>
                <p class="hint" style="color: var(--green); font-weight: 600;"><?= icon('check', 15) ?> This invoice is paid in full.</p>
            <?php endif; ?>

            <?php if ($payments): ?>
                <div class="payment-history">
                    <div class="small strong" style="color: var(--ink-soft);">Payment history</div>
                    <?php foreach ($payments as $payment): ?>
                        <div class="payment-history-row">
                            <div class="payment-info">
                                <div><span class="payment-amount"><?= money((float) $payment['amount']) ?></span> · <?= e(payment_method_label($payment['method'])) ?></div>
                                <div class="payment-meta"><?= e(format_date($payment['paid_at'])) ?><?= $payment['reference'] !== '' ? ' · Ref ' . '<span translate="no">' . e($payment['reference']) . '</span>' : '' ?></div>
                                <?php if ($payment['note'] !== ''): ?><div class="payment-meta" translate="no"><?= e($payment['note']) ?></div><?php endif; ?>
                            </div>
                            <?php if ($canManagePayments): ?>
                            <form method="post" action="/order_view.php?id=<?= $id ?>" data-confirm="Remove this payment of <?= e(money((float) $payment['amount'])) ?>?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete_payment">
                                <input type="hidden" name="payment_id" value="<?= (int) $payment['id'] ?>">
                                <button class="link-btn" type="submit" aria-label="Remove payment">Remove</button>
                            </form>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="card card-body">
            <h3 style="margin-bottom: 10px;">Job status</h3>
            <form class="status-form" method="post" action="/order_view.php?id=<?= $id ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_status">
                <select name="status" aria-label="Job status">
                    <?php foreach (order_statuses() as $statusKey => $statusName): ?>
                        <option value="<?= e($statusKey) ?>"<?= $order['status'] === $statusKey ? ' selected' : '' ?>><?= e($statusName) ?></option>
                    <?php endforeach; ?>
                </select>
                <button class="btn btn-secondary" type="submit">Update</button>
            </form>
            <div class="form-hint">Created <?= e(format_datetime($order['created_at'])) ?> · Last updated <?= e(format_datetime($order['updated_at'])) ?></div>
        </div>
    </aside>
</div>

<?php
render_footer();
