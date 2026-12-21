<?php
declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';

$user = require_tenant_user(true);
$garage = current_garage();

if (!$garage) {
    redirect('/login.php');
}
if (!garage_is_expired($garage)) {
    redirect('/');
}
if ($user['role'] === 'manager') {
    redirect('/billing.php');
}

$manager = fetch_one("SELECT name, email FROM users WHERE garage_id = ? AND role = 'manager' ORDER BY id LIMIT 1", [(int) $garage['id']]);

render_auth_header('Workshop access paused', 'The subscription for ' . $garage['name'] . ' has expired.');
?>
<div class="auth-note">
    <strong>This garage's subscription expired on <?= e(format_date($garage['expires_at'], 'l, j F Y')) ?>.</strong>
    The workshop pages are locked until the platform administrator attaches a bill with a new expiry date.
</div>

<?php if ($manager): ?>
    <p class="muted small" style="margin-bottom: 18px;">Please contact your garage manager, <strong><?= data_text($manager['name']) ?></strong>, at <a href="mailto:<?= e($manager['email']) ?>"><?= e($manager['email']) ?></a>.</p>
<?php endif; ?>

<div class="form-actions" style="margin-top: 0;">
    <form method="post" action="/logout.php">
        <?= csrf_field() ?>
        <button class="btn btn-primary" type="submit"><?= icon('log-out', 16) ?> Sign out</button>
    </form>
    <a class="btn btn-secondary" href="/account.php">Account settings</a>
</div>

<?php
render_auth_footer();
