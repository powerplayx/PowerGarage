<?php
declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';
require_tenant_user();

$id = request_id();
$order = get_order($id);
if (!$order) {
    abort_not_found('Repair order not found', 'This repair order does not exist, so a bill cannot be printed.');
}

$items = get_order_items($id);
$payments = get_order_payments($id);
$totals = order_full_totals($order, $items, $payments);

$paperSizes = print_paper_options();
$paper = normalize_print_paper(query_str('paper'));
if ($paper === '') {
    $paper = normalize_print_paper(setting('default_paper', 'A4'));
}
if ($paper === '') {
    $paper = 'A4';
}
$autoPrint = query_str('print') === '1';

$paperCss = $paperSizes[$paper]['css'];
$paperMargin = $paperSizes[$paper]['margin'];
$paperLabel = $paperSizes[$paper]['label'];

$businessName = setting('business_name', 'PowerGarage');
$logoUrl = garage_logo_url(tenant_garage_id());
$footerImageUrl = garage_footer_image_url(tenant_garage_id());
$businessAddress = setting('business_address', '');
$businessPhone = setting('business_phone', '');
$businessEmail = setting('business_email', '');
$taxId = setting('tax_id', '');
$invoiceFooter = setting('invoice_footer', '');

$status = $order['status'];
$statusLabel = status_label($status);

if ($status === 'cancelled') {
    $payStatus = 'Cancelled';
    $payClass = 'cancelled';
} elseif ($totals['total'] <= 0.004) {
    $payStatus = 'No charge';
    $payClass = 'neutral';
} elseif ($totals['balance'] <= 0.004) {
    $payStatus = 'Paid';
    $payClass = 'paid';
} elseif ($totals['paid'] > 0.004) {
    $payStatus = 'Partially paid';
    $payClass = 'partial';
} else {
    $payStatus = 'Unpaid';
    $payClass = 'unpaid';
}

header('Content-Type: text/html; charset=UTF-8');
?>
<!doctype html>
<html lang="<?= e(current_language()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="pg-base-path" content="<?= e(PG_BASE_PATH) ?>">
    <meta name="pg-version" content="<?= e(app_version()) ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Invoice <?= data_text($order['order_no']) ?> · <?= data_text($businessName) ?></title>
    <link rel="icon" href="/assets/favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="/assets/invoice.css?v=<?= e(app_version()) ?>">
    <style>
        @page {
            size: <?= e($paperCss) ?>;
            margin: <?= e($paperMargin) ?>;
        }
    </style>
    <?php if ($paper === 'THERMAL'): ?>
        <style id="thermal-page-style">@page { size: <?= e($paperCss) ?>; margin: <?= e($paperMargin) ?>; }</style>
    <?php endif; ?>
</head>
<body class="paper-<?= e(strtolower($paper)) ?>">
<div class="preview-toolbar no-print">
    <div class="toolbar-group">
        <a class="toolbar-link" href="/order_view.php?id=<?= $id ?>">← Back to repair order</a>
        <span class="toolbar-paper-label">Bill preview · <?= e($paperLabel) ?></span>
    </div>
    <div class="toolbar-group">
        <a class="toolbar-link" href="<?= e(language_switch_url(current_language() === 'th' ? 'en' : 'th')) ?>" title="<?= e(current_language() === 'th' ? 'Switch to English' : 'Switch to Thai') ?>" aria-label="<?= e(current_language() === 'th' ? 'Switch to English' : 'Switch to Thai') ?>"><?= current_language() === 'th' ? 'EN' : 'ไทย' ?></a>
        <span class="toolbar-paper-label">Paper</span>
        <?php foreach ($paperSizes as $paperKey => $paperInfo): ?>
            <a class="paper-option<?= $paper === $paperKey ? ' is-current' : '' ?>" href="/invoice.php?id=<?= $id ?>&paper=<?= e($paperKey) ?>"><?= e($paperInfo['button']) ?></a>
        <?php endforeach; ?>
        <button class="print-button" type="button" onclick="window.print()">Print / Save PDF</button>
    </div>
</div>

<div class="preview-wrap">
    <article class="sheet">
        <?php if ($status === 'cancelled'): ?>
            <div class="watermark">CANCELLED</div>
        <?php endif; ?>

        <header class="invoice-header">
            <div class="company-block">
                <div class="company-brand">
                    <span class="company-mark<?= $logoUrl !== '' ? ' has-logo' : '' ?>">
                        <?php if ($logoUrl !== ''): ?><img src="<?= e($logoUrl) ?>" alt=""><?php else: ?><?= icon('wrench', 24) ?><?php endif; ?>
                    </span>
                    <div>
                        <div class="company-name"><?= data_text($businessName) ?></div>
                        <div class="company-tagline">Vehicle service &amp; repair</div>
                    </div>
                </div>
                <div class="company-details">
                    <?php if ($businessAddress !== ''): ?><div><?= nl2br(e($businessAddress)) ?></div><?php endif; ?>
                    <div class="company-contact">
                        <?php if ($businessPhone !== ''): ?><span>Tel. <?= e($businessPhone) ?></span><?php endif; ?>
                        <?php if ($businessEmail !== ''): ?><span><?= e($businessEmail) ?></span><?php endif; ?>
                    </div>
                    <?php if ($taxId !== ''): ?><div>Tax ID: <strong><?= e($taxId) ?></strong></div><?php endif; ?>
                </div>
            </div>

            <div class="invoice-title-block">
                <div class="invoice-kicker">Customer bill</div>
                <h1 class="invoice-title">INVOICE</h1>
                <table class="invoice-meta">
                    <tr>
                        <th>Invoice no.</th>
                        <td class="mono"><?= e($order['order_no']) ?></td>
                    </tr>
                    <tr>
                        <th>Service date</th>
                        <td><?= e(format_date($order['service_date'], 'd M Y')) ?></td>
                    </tr>
                    <tr>
                        <th>Issued</th>
                        <td><?= e(localize_date_string(date('d M Y'))) ?></td>
                    </tr>
                    <tr>
                        <th>Status</th>
                        <td><span class="status-pill status-<?= e($payClass) ?>"><?= e($payStatus) ?></span></td>
                    </tr>
                </table>
            </div>
        </header>

        <section class="bill-grid">
            <div class="bill-box">
                <h3>Bill to</h3>
                <div class="bill-name" translate="no"><?= data_text($order['customer_name']) ?></div>
                <div class="bill-lines">
                    <?php if ($order['customer_phone'] !== ''): ?><div><span class="bill-label">Mobile</span> <?= e($order['customer_phone']) ?></div><?php endif; ?>
                    <?php if ($order['customer_email'] !== ''): ?><div><span class="bill-label">Email</span> <?= e($order['customer_email']) ?></div><?php endif; ?>
                    <?php if ($order['customer_address']): ?><div class="bill-address" translate="no"><?= nl2br(e($order['customer_address'])) ?></div><?php endif; ?>
                </div>
            </div>
            <div class="bill-box">
                <h3>Vehicle</h3>
                <div class="bill-plate" translate="no"><?= data_text(plate_text($order)) ?></div>
                <div class="bill-lines">
                    <?php if (vehicle_name($order) !== ''): ?><div><span class="bill-label">Model</span> <?= data_text(vehicle_name($order)) ?></div><?php endif; ?>
                    <?php if (!empty($order['vin'])): ?><div><span class="bill-label">VIN</span> <span class="mono"><?= e($order['vin']) ?></span></div><?php endif; ?>
                    <div><span class="bill-label">Mileage in</span> <?= $order['mileage_in'] !== null ? number_format((int) $order['mileage_in']) . ' km' : '—' ?></div>
                    <?php if ($order['color'] !== ''): ?><div><span class="bill-label">Colour</span> <?= e($order['color']) ?></div><?php endif; ?>
                </div>
            </div>
        </section>

        <table class="invoice-table">
            <thead>
            <tr>
                <th class="col-no">#</th>
                <th class="col-type">Type</th>
                <th>Description</th>
                <th class="col-qty">Qty</th>
                <th class="col-price">Unit price</th>
                <th class="col-amount">Amount</th>
            </tr>
            </thead>
            <tbody>
            <?php if (!$items): ?>
                <tr><td colspan="6" class="table-empty">No parts or labour items have been added to this repair order.</td></tr>
            <?php else: ?>
                <?php foreach ($items as $index => $item): ?>
                    <tr>
                        <td class="col-no"><?= $index + 1 ?></td>
                        <td class="col-type"><span class="type-label type-<?= e($item['item_type']) ?>"><?= e(item_type_label($item['item_type'])) ?></span></td>
                        <td class="col-desc" translate="no"><?= e($item['description']) ?></td>
                        <td class="col-qty"><?= e(format_qty((float) $item['quantity'])) ?></td>
                        <td class="col-price"><?= money((float) $item['unit_price']) ?></td>
                        <td class="col-amount"><?= money((float) $item['quantity'] * (float) $item['unit_price']) ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>

        <div class="invoice-bottom">
            <div class="payment-panel">
                <?php if ($payments): ?>
                    <h3>Payments received</h3>
                    <table class="payment-table">
                        <thead>
                        <tr><th>Date</th><th>Method</th><th>Reference</th><th class="right">Amount</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($payments as $payment): ?>
                            <tr>
                                <td><?= e(format_date($payment['paid_at'])) ?></td>
                                <td><?= e(payment_method_label($payment['method'])) ?></td>
                                <td><?= e($payment['reference'] !== '' ? $payment['reference'] : '—') ?></td>
                                <td class="right"><?= money((float) $payment['amount']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php elseif ($status === 'cancelled'): ?>
                    <div class="payment-note is-cancelled">This repair order has been cancelled.</div>
                <?php elseif ($totals['total'] > 0.004 && $totals['balance'] > 0.004): ?>
                    <div class="payment-note">Payment is due. Please pay the balance shown on this bill.</div>
                <?php endif; ?>
                <?php if ($status === 'completed' && $totals['balance'] <= 0.004 && $totals['total'] > 0.004): ?>
                    <div class="payment-note is-paid">Paid in full — thank you.</div>
                <?php endif; ?>
            </div>

            <div class="totals-block">
                <div class="total-line"><span>Subtotal</span><strong><?= money($totals['subtotal']) ?></strong></div>
                <?php if ($totals['discount'] > 0.004): ?>
                    <div class="total-line"><span>Discount</span><strong>-<?= money($totals['discount']) ?></strong></div>
                <?php endif; ?>
                <?php if ($totals['tax_rate'] > 0.004 || $totals['tax'] > 0.004): ?>
                    <div class="total-line"><span>VAT (<?= e(format_qty($totals['tax_rate'])) ?>%)</span><strong><?= money($totals['tax']) ?></strong></div>
                <?php endif; ?>
                <div class="total-line total-grand"><span>Total</span><strong><?= money($totals['total']) ?></strong></div>
                <div class="total-line"><span>Amount paid</span><strong><?= money($totals['paid']) ?></strong></div>
                <div class="total-line total-balance<?= $totals['balance'] <= 0.004 ? ' is-settled' : '' ?>">
                    <span><?= $totals['balance'] <= 0.004 ? 'Balance' : 'Balance due' ?></span>
                    <strong><?= money($totals['balance']) ?></strong>
                </div>
            </div>
        </div>

        <?php if ($footerImageUrl !== ''): ?>
            <div class="invoice-footer-image">
                <img src="<?= e($footerImageUrl) ?>" alt="">
            </div>
        <?php endif; ?>

        <?php if ($invoiceFooter !== ''): ?>
            <div class="invoice-footer"><?= nl2br(e($invoiceFooter)) ?></div>
        <?php endif; ?>

        <div class="signature-grid">
            <div class="signature">
                <div class="signature-line"></div>
                <div class="signature-label">Customer signature</div>
            </div>
            <div class="signature">
                <div class="signature-line"></div>
                <div class="signature-label">Received by / authorised person</div>
            </div>
        </div>

        <div class="invoice-bottom-note">
            <?= data_text($businessName) ?><?= $businessPhone !== '' ? ' · ' . e($businessPhone) : '' ?><?= $taxId !== '' ? ' · Tax ID ' . e($taxId) : '' ?>
        </div>
    </article>
</div>

<?php if ($paper === 'THERMAL'): ?>
<script>
    (function () {
        var pageStyle = document.getElementById('thermal-page-style');
        var sheet = document.querySelector('.sheet');
        if (!pageStyle || !sheet) return;
        function updateThermalPage() {
            var heightPx = sheet.getBoundingClientRect().height;
            if (heightPx <= 0) return;
            var heightMm = Math.ceil(heightPx * 25.4 / 96) + 1;
            pageStyle.textContent = '@page { size: 80mm ' + heightMm + 'mm; margin: <?= e($paperMargin) ?>; }';
        }
        window.addEventListener('load', updateThermalPage);
        window.addEventListener('beforeprint', updateThermalPage);
        window.addEventListener('resize', updateThermalPage);
        if (document.fonts && document.fonts.ready) {
            document.fonts.ready.then(updateThermalPage);
        }
        if (document.readyState === 'complete') updateThermalPage();
    })();
</script>
<?php endif; ?>

<?php if ($autoPrint): ?>
<script>
    window.addEventListener('load', function () {
        window.setTimeout(function () { window.print(); }, 300);
    });
</script>
<?php endif; ?>
</body>
</html>
