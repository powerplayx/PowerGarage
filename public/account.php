<?php
declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';

require_login();
$user = current_user();
$isAdmin = is_admin($user);
$canEditEmail = $isAdmin;
$profileErrors = [];
$passwordErrors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = post_str('action');

    if ($action === 'profile') {
        $name = clean_text(post_str('name'), 150);
        $email = $canEditEmail ? normalize_email(post_str('email')) : (string) $user['email'];

        if ($name === '') {
            $profileErrors['name'] = 'Enter your name.';
        }
        if ($canEditEmail) {
            if (!valid_email($email)) {
                $profileErrors['email'] = 'Enter a valid email address.';
            } else {
                $stmt = db()->prepare('SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?');
                $stmt->execute([$email, (int) $user['id']]);
                if ((int) $stmt->fetchColumn() > 0) {
                    $profileErrors['email'] = 'That email address is already used by another account.';
                }
            }
        }

        if (!$profileErrors) {
            $stmt = db()->prepare('UPDATE users SET name = ?, email = ? WHERE id = ?');
            $stmt->execute([$name, $email, (int) $user['id']]);
            flash('success', 'Profile updated.');
            redirect('/account.php');
        }
    }

    if ($action === 'password') {
        $currentPassword = post_str('current_password');
        $newPassword = post_str('new_password');
        $confirmPassword = post_str('confirm_password');

        if ($currentPassword === '' || !password_verify($currentPassword, (string) $user['password_hash'])) {
            $passwordErrors['current_password'] = 'Your current password is incorrect.';
        }
        $passwordErrors['new_password'] = password_policy_errors($newPassword)[0] ?? null;
        if ($passwordErrors['new_password'] === null) {
            unset($passwordErrors['new_password']);
        }
        if ($newPassword === '') {
            $passwordErrors['new_password'] = 'Enter a new password.';
        } elseif ($newPassword === $currentPassword) {
            $passwordErrors['new_password'] = 'Choose a password different from your current one.';
        }
        if ($newPassword !== $confirmPassword) {
            $passwordErrors['confirm_password'] = 'The passwords do not match.';
        }

        if (!$passwordErrors) {
            $stmt = db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
            $stmt->execute([password_hash($newPassword, PASSWORD_DEFAULT), (int) $user['id']]);
            session_regenerate_id(true);
            flash('success', 'Password changed.');
            redirect('/account.php');
        }
    }
}

$garage = current_garage();
$backUrl = $isAdmin ? '/admin/' : '/';

if ($isAdmin) {
    render_admin_header('Account settings', 'account');
} else {
    render_header('Account settings', 'account');
}
page_heading(
    'Account settings',
    'Manage your profile and sign-in password.',
    '<a class="btn btn-secondary" href="' . e($backUrl) . '">' . icon('arrow-left', 16) . ' ' . ($isAdmin ? 'Admin console' : 'Dashboard') . '</a>'
);
?>

<div class="grid grid-sidebar">
    <div>
        <div class="card form-card">
            <div class="form-section">
                <div class="form-section-title"><?= icon('user', 15) ?> Profile</div>
                <form method="post" action="/account.php">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="profile">
                    <div class="form-grid">
                        <div class="form-field">
                            <label for="name">Name <span class="required">*</span></label>
                            <input id="name" name="name" type="text" value="<?= data_text($user['name']) ?>" maxlength="150" required autocomplete="name"<?= isset($profileErrors['name']) ? ' class="is-invalid"' : '' ?>>
                            <?php if (isset($profileErrors['name'])): ?><div class="field-error"><?= data_text($profileErrors['name']) ?></div><?php endif; ?>
                        </div>
                        <div class="form-field">
                            <label for="email">Email address</label>
                            <input id="email" name="email" type="email" value="<?= e($user['email']) ?>" required<?= $canEditEmail ? '' : ' readonly' ?><?= isset($profileErrors['email']) ? ' class="is-invalid"' : '' ?>>
                            <?php if (isset($profileErrors['email'])): ?><div class="field-error"><?= e($profileErrors['email']) ?></div><?php endif; ?>
                            <div class="form-hint">
                                <?php if ($canEditEmail): ?>
                                    New-garage notifications are sent to administrator email addresses when PG_ADMIN_EMAIL is not set.
                                <?php elseif (is_manager($user)): ?>
                                    Your sign-in email is fixed. Contact the platform administrator if it must change.
                                <?php else: ?>
                                    Ask your garage manager to change your sign-in email.
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div class="form-actions">
                        <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Save profile</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card form-card">
            <div class="form-section">
                <div class="form-section-title"><?= icon('key', 15) ?> Change password</div>
                <form method="post" action="/account.php">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="password">
                    <div class="form-grid">
                        <div class="form-field full">
                            <label for="current_password">Current password <span class="required">*</span></label>
                            <input id="current_password" name="current_password" type="password" required autocomplete="current-password"<?= isset($passwordErrors['current_password']) ? ' class="is-invalid"' : '' ?>>
                            <?php if (isset($passwordErrors['current_password'])): ?><div class="field-error"><?= e($passwordErrors['current_password']) ?></div><?php endif; ?>
                        </div>
                        <div class="form-field">
                            <label for="new_password">New password <span class="required">*</span></label>
                            <input id="new_password" name="new_password" type="password" required autocomplete="new-password"<?= isset($passwordErrors['new_password']) ? ' class="is-invalid"' : '' ?>>
                            <?php if (isset($passwordErrors['new_password'])): ?><div class="field-error"><?= e($passwordErrors['new_password']) ?></div><?php endif; ?>
                            <div class="form-hint">8+ characters with a letter and a number.</div>
                        </div>
                        <div class="form-field">
                            <label for="confirm_password">Confirm new password <span class="required">*</span></label>
                            <input id="confirm_password" name="confirm_password" type="password" required autocomplete="new-password"<?= isset($passwordErrors['confirm_password']) ? ' class="is-invalid"' : '' ?>>
                            <?php if (isset($passwordErrors['confirm_password'])): ?><div class="field-error"><?= e($passwordErrors['confirm_password']) ?></div><?php endif; ?>
                        </div>
                    </div>
                    <div class="form-actions">
                        <button class="btn btn-primary" type="submit"><?= icon('lock', 16) ?> Change password</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <aside class="order-aside">
        <div class="card card-body">
            <h3 style="margin-bottom: 12px;">Account</h3>
            <dl class="definition">
                <div><dt>Role</dt><dd><?= role_badge((string) $user['role']) ?></dd></div>
                <div style="margin-top: 10px;"><dt>Email</dt><dd class="mono" style="font-size: 12px;"><?= e($user['email']) ?></dd></div>
                <?php if ($garage): ?>
                    <div style="margin-top: 10px;"><dt>Garage</dt><dd><a href="/billing.php"><?= data_text($garage['name']) ?></a></dd></div>
                    <div style="margin-top: 10px;"><dt>Subscription</dt><dd><?= garage_status_badge($garage) ?> <?= e($garage['expires_at'] ? 'until ' . format_date($garage['expires_at']) : '') ?></dd></div>
                <?php endif; ?>
            </dl>
            <?php if ($garage && is_manager($user)): ?>
                <div class="form-actions" style="margin-top: 16px; padding-top: 14px;">
                    <a class="btn btn-secondary btn-sm" href="/billing.php"><?= icon('credit-card', 15) ?> Billing &amp; expiry</a>
                </div>
            <?php endif; ?>
        </div>
        <div class="card card-body">
            <h3 style="margin-bottom: 8px;">Appearance</h3>
            <p class="form-hint" style="margin-bottom: 12px;">Switch between light and dark. The choice is saved in this browser.</p>
            <?php render_theme_toggle('btn btn-secondary btn-sm theme-toggle-labeled', true); ?>
        </div>
        <div class="card card-body">
            <h3 style="margin-bottom: 8px;">Language</h3>
            <p class="form-hint" style="margin-bottom: 12px;">Choose the interface language. The choice is saved in this browser.</p>
            <div class="lang-choices" role="group" aria-label="Language">
                <?php foreach (supported_languages() as $languageCode => $languageName): ?>
                    <a class="btn btn-sm<?= current_language() === $languageCode ? ' btn-primary' : ' btn-secondary' ?>" href="<?= e(language_switch_url($languageCode)) ?>" lang="<?= e($languageCode) ?>"><?= e($languageName) ?></a>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="card card-body">
            <h3 style="margin-bottom: 10px;">Signed in as</h3>
            <div class="mini-item" style="padding: 0; border: 0;">
                <span class="avatar"><?= data_text(initials((string) $user['name'])) ?></span>
                <span class="mini-body">
                    <span class="mini-title"><?= data_text($user['name']) ?></span>
                    <span class="mini-sub"><?= e(role_label((string) $user['role'])) ?></span>
                </span>
            </div>
        </div>
    </aside>
</div>

<?php
if ($isAdmin) {
    render_admin_footer();
} else {
    render_footer();
}
