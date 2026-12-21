<?php
declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';

if (current_user()) {
    redirect(home_path_for_user(current_user()));
}

$email = normalize_email(query_str('email'));
$action = $_SERVER['REQUEST_METHOD'] === 'POST' ? post_str('action', 'verify') : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    if ($action === 'resend') {
        $postEmail = normalize_email(post_str('email'));
        $pending = $postEmail !== '' && valid_email($postEmail) ? manager_verification_pending($postEmail) : null;

        if ($pending) {
            $lastSent = !empty($pending['verification_sent_at']) ? strtotime((string) $pending['verification_sent_at']) : 0;
            if ($lastSent > time() - 60) {
                flash('warning', 'Please wait a minute before requesting another code.');
            } else {
                $verification = issue_manager_verification_code((int) $pending['id']);
                $user = fetch_one('SELECT * FROM users WHERE id = ?', [(int) $pending['id']]);
                $garage = garage_by_id((int) $pending['garage_id']);
                $result = send_verification_email($user, $garage, $verification['code']);
                if ($result['ok']) {
                    flash('success', 'If that email needs verification, a new 6-digit code has been sent.');
                } else {
                    flash('warning', 'A new code was generated, but the email could not be sent. Try again or ask the administrator to check the email log.');
                }
            }
        } else {
            flash('success', 'If that email needs verification, a new 6-digit code has been sent.');
        }

        redirect('/verify.php?email=' . rawurlencode($postEmail));
    }

    $postEmail = normalize_email(post_str('email'));
    $code = preg_replace('/\D+/', '', post_str('code')) ?? '';

    if ($postEmail === '' || !valid_email($postEmail)) {
        flash('error', 'Enter the email address used for registration.');
        redirect('/verify.php');
    }
    if (strlen($code) !== 6) {
        flash('error', 'Enter the 6-digit code from your verification email.');
        redirect('/verify.php?email=' . rawurlencode($postEmail));
    }

    $pending = manager_verification_pending($postEmail);
    if (!$pending) {
        flash('error', 'That email is not awaiting verification. If it is already verified, please sign in.');
        redirect('/login.php');
    }

    if (!empty($pending['verification_expires_at']) && strtotime((string) $pending['verification_expires_at']) < time()) {
        flash('error', 'That verification code has expired. Request a new code and try again.');
        redirect('/verify.php?email=' . rawurlencode($postEmail));
    }
    if ((int) $pending['verification_attempts'] >= 5) {
        flash('error', 'Too many incorrect attempts. Request a new verification code.');
        redirect('/verify.php?email=' . rawurlencode($postEmail));
    }
    if (empty($pending['verification_code_hash']) || !password_verify($code, (string) $pending['verification_code_hash'])) {
        $stmt = db()->prepare('UPDATE users SET verification_attempts = verification_attempts + 1 WHERE id = ?');
        $stmt->execute([(int) $pending['id']]);
        flash('error', 'The verification code is incorrect. Check the code and try again.');
        redirect('/verify.php?email=' . rawurlencode($postEmail));
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            "SELECT * FROM users WHERE id = ? AND role = 'manager' AND email_verified_at IS NULL FOR UPDATE"
        );
        $stmt->execute([(int) $pending['id']]);
        $lockedUser = $stmt->fetch();

        if (!$lockedUser) {
            $pdo->rollBack();
            flash('info', 'This email is already verified. Please sign in.');
            redirect('/login.php');
        }

        $stmt = $pdo->prepare(
            'UPDATE users
             SET email_verified_at = NOW(), verification_code_hash = NULL, verification_expires_at = NULL,
                 verification_sent_at = NULL, verification_attempts = 0
             WHERE id = ?'
        );
        $stmt->execute([(int) $lockedUser['id']]);

        // A newly verified garage gets the trial expiry from the same date as
        // the verification timestamp. An administrator-set expiry is kept.
        $trialDays = max(0, PG_TRIAL_DAYS);
        $stmt = $pdo->prepare(
            'UPDATE garages
             SET verified_at = COALESCE(verified_at, NOW()),
                 expires_at = COALESCE(expires_at, DATE_ADD(CURDATE(), INTERVAL ' . $trialDays . ' DAY))
             WHERE id = ?'
        );
        $stmt->execute([(int) $lockedUser['garage_id']]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    $verifiedUser = fetch_one('SELECT * FROM users WHERE id = ?', [(int) $pending['id']]);
    $verifiedGarage = garage_by_id((int) $pending['garage_id']);
    $notification = send_new_garage_admin_email($verifiedGarage, $verifiedUser);

    if ($notification['ok']) {
        flash('success', 'Email verified. You can now sign in to your garage.');
    } else {
        flash('success', 'Email verified. You can now sign in to your garage.');
        flash('warning', 'The administrator notification email could not be sent. The new garage is still verified.');
    }
    redirect('/login.php');
}

render_auth_header('Verify your email', 'Enter the 6-digit code we sent to your manager email address.');
?>

<?php if (mail_driver() === 'log'): ?>
    <div class="auth-note">
        <strong>Local email capture is active.</strong> Outgoing email is stored in the administrator Email log instead of being delivered to an external inbox. The administrator can retrieve the code there, or SMTP can be configured in <span class="mono">config.php</span>.
    </div>
<?php endif; ?>

<form class="auth-form" method="post" action="/verify.php">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="verify">
    <div class="form-field">
        <label for="verify_email">Manager email</label>
        <input id="verify_email" name="email" type="email" value="<?= e($email) ?>" required autocomplete="email" placeholder="manager@example.com">
    </div>
    <div class="form-field">
        <label for="code">6-digit verification code</label>
        <input id="code" name="code" class="auth-code" type="text" inputmode="numeric" pattern="\d{6}" maxlength="6" required autocomplete="one-time-code" placeholder="000000">
    </div>
    <div class="form-actions">
        <button class="btn btn-primary btn-block btn-lg" type="submit"><?= icon('mail-open', 17) ?> Verify email</button>
    </div>
</form>

<form method="post" action="/verify.php" class="auth-links" style="border-top: 0; padding-top: 6px; margin-top: 8px;">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="resend">
    <input type="hidden" name="email" value="<?= e($email) ?>">
    <button class="btn btn-ghost btn-sm" type="submit"><?= icon('refresh', 15) ?> Resend code</button>
</form>

<div class="auth-links">
    <p>Already verified? <a href="/login.php">Sign in</a></p>
    <p class="small">New here? <a href="/register.php">Register a garage</a></p>
</div>

<?php
render_auth_footer();
