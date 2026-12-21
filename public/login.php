<?php
declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';

if (current_user()) {
    redirect(home_path_for_user(current_user()));
}

$email = '';
$loginError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $email = normalize_email(post_str('email'));
    $password = post_str('password');

    if ($email === '' || $password === '') {
        $loginError = 'Enter your email address and password.';
    } elseif (!valid_email($email)) {
        $loginError = 'Enter a valid email address.';
    } else {
        $stmt = db()->prepare('SELECT * FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, (string) $user['password_hash'])) {
            $loginError = 'The email address or password is incorrect.';
        } elseif (!(int) $user['is_active']) {
            $loginError = 'This account has been deactivated. Ask your garage manager for access.';
        } elseif (empty($user['email_verified_at'])) {
            flash('info', 'Please verify your email before signing in. Enter the code sent to ' . $email . '.');
            redirect('/verify.php?email=' . rawurlencode($email));
        } else {
            if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
                $stmt = db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
                $stmt->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
            }

            auth_login($user);
            flash('success', 'Signed in as ' . data_marker($user['name']) . '.');
            redirect(home_path_for_user($user));
        }
    }
}

render_auth_header('Welcome back', 'Sign in to your garage or the administrator console.');
?>

<?php if ($loginError !== ''): ?>
    <div class="flash flash-error" role="alert" style="margin-bottom: 16px;">
        <span class="flash-icon"><?= icon('alert', 18) ?></span>
        <span class="flash-text"><?= e($loginError) ?></span>
    </div>
<?php endif; ?>

<form class="auth-form" method="post" action="/login.php">
    <?= csrf_field() ?>
    <div class="form-field">
        <label for="email">Email address</label>
        <input id="email" name="email" type="email" value="<?= e($email) ?>" required autocomplete="email" autofocus placeholder="you@example.com">
    </div>
    <div class="form-field">
        <label for="password">Password</label>
        <input id="password" name="password" type="password" required autocomplete="current-password" placeholder="Your password">
    </div>
    <div class="form-actions">
        <button class="btn btn-primary btn-block btn-lg" type="submit"><?= icon('log-in', 17) ?> Sign in</button>
    </div>
</form>

<div class="auth-links">
    <p>New garage? <a href="/register.php">Register your garage</a></p>
    <p class="small">Garage managers register here; technicians and labor are added by their manager.</p>
</div>

<?php
render_auth_footer();
