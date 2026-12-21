<?php
declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';

if (current_user()) {
    redirect(home_path_for_user(current_user()));
}

$values = [
    'garage_name' => '',
    'garage_phone' => '',
    'garage_address' => '',
    'manager_name' => '',
    'manager_email' => '',
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $values = [
        'garage_name' => clean_text(post_str('garage_name'), 150),
        'garage_phone' => clean_text(post_str('garage_phone'), 50),
        'garage_address' => clean_text(post_str('garage_address'), 1500),
        'manager_name' => clean_text(post_str('manager_name'), 150),
        'manager_email' => normalize_email(post_str('manager_email')),
    ];
    $password = post_str('password');
    $passwordConfirm = post_str('password_confirm');

    if ($values['garage_name'] === '') {
        $errors['garage_name'] = 'Enter the name of the garage.';
    }
    if ($values['garage_phone'] === '') {
        $errors['garage_phone'] = 'Enter a contact phone number for the garage.';
    } elseif (!preg_match('/\d/', $values['garage_phone'])) {
        $errors['garage_phone'] = 'Enter a valid garage phone number.';
    }
    if ($values['manager_name'] === '') {
        $errors['manager_name'] = 'Enter the garage manager’s name.';
    }
    if ($values['manager_email'] === '' || !valid_email($values['manager_email'])) {
        $errors['manager_email'] = 'Enter a valid manager email address.';
    } else {
        $stmt = db()->prepare('SELECT COUNT(*) FROM users WHERE email = ?');
        $stmt->execute([$values['manager_email']]);
        if ((int) $stmt->fetchColumn() > 0) {
            $errors['manager_email'] = 'An account with this email address already exists.';
        }
    }
    foreach (password_policy_errors($password) as $passwordError) {
        $errors['password'] = $passwordError;
    }
    if ($password !== $passwordConfirm) {
        $errors['password_confirm'] = 'The passwords do not match.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$errors) {
    $pdo = db();
    $pdo->beginTransaction();

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO garages (name, phone, email, address) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([
            $values['garage_name'],
            $values['garage_phone'],
            $values['manager_email'],
            $values['garage_address'] !== '' ? $values['garage_address'] : null,
        ]);
        $garageId = (int) $pdo->lastInsertId();

        seed_garage_settings(
            $garageId,
            $values['garage_name'],
            $values['garage_phone'],
            $values['manager_email'],
            $values['garage_address']
        );

        $stmt = $pdo->prepare(
            'INSERT INTO users (garage_id, name, email, password_hash, role, is_active, email_verified_at)
             VALUES (?, ?, ?, ?, \'manager\', 1, NULL)'
        );
        $stmt->execute([
            $garageId,
            $values['manager_name'],
            $values['manager_email'],
            password_hash($password, PASSWORD_DEFAULT),
        ]);
        $userId = (int) $pdo->lastInsertId();

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if (str_contains($e->getMessage(), 'Duplicate entry') && str_contains($e->getMessage(), 'uq_users_email')) {
            $errors['manager_email'] = 'An account with this email address already exists.';
        } else {
            throw $e;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$errors) {
    $user = fetch_one('SELECT * FROM users WHERE id = ?', [$userId]);
    $garage = garage_by_id((int) $garageId);
    $verification = issue_manager_verification_code((int) $userId);
    $mailResult = send_verification_email($user, $garage, $verification['code']);

    if ($mailResult['ok']) {
        flash('success', 'Garage registered. Check your email for the 6-digit verification code.');
    } else {
        flash('warning', 'Garage registered, but the verification email could not be sent. Use “Resend code” on the next page or ask the administrator to check the email log.');
    }

    redirect('/verify.php?email=' . rawurlencode($values['manager_email']));
}

render_auth_header(
    'Register your garage',
    'Create a garage and its manager account. The manager email must be verified before the garage can sign in.',
    true
);
?>

<?php if ($errors): ?>
    <div class="flash flash-error" role="alert" style="margin-bottom: 18px;">
        <span class="flash-icon"><?= icon('alert', 18) ?></span>
        <span class="flash-text">
            <?php foreach ($errors as $error): ?><span style="display: block;"><?= e($error) ?></span><?php endforeach; ?>
        </span>
    </div>
<?php endif; ?>

<div class="auth-note">
    <strong>How registration works:</strong> we email a 6-digit code to the manager. After it is confirmed, the platform administrator is notified, and a <?= PG_TRIAL_DAYS ?>-day trial starts on the verification date. The administrator can then attach the subscription bill and set the expiry date.
</div>

<form method="post" action="/register.php">
    <?= csrf_field() ?>
    <div class="form-grid">
        <div class="form-field">
            <label for="garage_name">Garage name <span class="required">*</span></label>
            <input id="garage_name" name="garage_name" type="text" value="<?= e($values['garage_name']) ?>" maxlength="150" required placeholder="e.g. PowerGarage"<?= isset($errors['garage_name']) ? ' class="is-invalid"' : '' ?>>
        </div>
        <div class="form-field">
            <label for="garage_phone">Garage phone <span class="required">*</span></label>
            <input id="garage_phone" name="garage_phone" type="tel" value="<?= e($values['garage_phone']) ?>" maxlength="50" required placeholder="e.g. 02-555-0100"<?= isset($errors['garage_phone']) ? ' class="is-invalid"' : '' ?>>
        </div>
        <div class="form-field full">
            <label for="garage_address">Garage address <span class="optional">optional</span></label>
            <input id="garage_address" name="garage_address" type="text" value="<?= e($values['garage_address']) ?>" maxlength="1500" placeholder="Street, district, province">
        </div>
        <div class="form-field">
            <label for="manager_name">Manager name <span class="required">*</span></label>
            <input id="manager_name" name="manager_name" type="text" value="<?= data_text($values['manager_name']) ?>" maxlength="150" required autocomplete="name" placeholder="Full name"<?= isset($errors['manager_name']) ? ' class="is-invalid"' : '' ?>>
        </div>
        <div class="form-field">
            <label for="manager_email">Manager email <span class="required">*</span></label>
            <input id="manager_email" name="manager_email" type="email" value="<?= e($values['manager_email']) ?>" maxlength="190" required autocomplete="email" placeholder="manager@example.com"<?= isset($errors['manager_email']) ? ' class="is-invalid"' : '' ?>>
            <?php if (isset($errors['manager_email'])): ?><div class="field-error"><?= e($errors['manager_email']) ?></div><?php endif; ?>
        </div>
        <div class="form-field">
            <label for="password">Password <span class="required">*</span></label>
            <input id="password" name="password" type="password" required autocomplete="new-password" placeholder="At least 8 characters"<?= isset($errors['password']) ? ' class="is-invalid"' : '' ?>>
            <?php if (isset($errors['password'])): ?><div class="field-error"><?= e($errors['password']) ?></div><?php endif; ?>
            <div class="form-hint">Use 8+ characters with at least one letter and one number.</div>
        </div>
        <div class="form-field">
            <label for="password_confirm">Confirm password <span class="required">*</span></label>
            <input id="password_confirm" name="password_confirm" type="password" required autocomplete="new-password" placeholder="Repeat your password"<?= isset($errors['password_confirm']) ? ' class="is-invalid"' : '' ?>>
            <?php if (isset($errors['password_confirm'])): ?><div class="field-error"><?= e($errors['password_confirm']) ?></div><?php endif; ?>
        </div>
    </div>

    <div class="form-actions">
        <button class="btn btn-primary btn-block btn-lg" type="submit"><?= icon('building', 17) ?> Register garage</button>
    </div>
</form>

<div class="auth-links">
    <p>Already registered? <a href="/login.php">Sign in</a></p>
</div>

<?php
render_auth_footer();
