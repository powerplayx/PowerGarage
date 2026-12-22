<?php
declare(strict_types=1);

require __DIR__ . '/../../app/bootstrap.php';
require_admin();

$garageId = request_id();
$garage = garage_by_id($garageId);
if (!$garage) {
    abort_admin_not_found('Garage not found', 'That garage record does not exist.');
}

$manager = fetch_one(
    "SELECT * FROM users WHERE garage_id = ? AND role = 'manager' ORDER BY id LIMIT 1",
    [$garageId]
);

$roleOptions = [
    'manager' => role_label('manager'),
    'technician' => role_label('technician'),
    'labor' => role_label('labor'),
];

$values = [
    'role' => $manager ? (string) $manager['role'] : 'manager',
    'is_active' => $manager ? (int) $manager['is_active'] : 1,
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    if (!$manager) {
        flash('error', 'This garage has no manager account to update.');
        redirect('/admin/garage.php?id=' . $garageId);
    }

    $values = [
        'role' => post_str('role', 'manager'),
        'is_active' => isset($_POST['is_active']) ? 1 : 0,
    ];
    $password = post_str('password');
    $passwordConfirm = post_str('password_confirm');

    if (!array_key_exists($values['role'], $roleOptions)) {
        $errors['role'] = 'Choose a valid role.';
    }
    if ($password !== '') {
        foreach (password_policy_errors($password) as $passwordError) {
            $errors['password'] = $passwordError;
        }
        if ($password !== $passwordConfirm) {
            $errors['password_confirm'] = 'The passwords do not match.';
        }
    }

    if (!$errors) {
        $stmt = db()->prepare(
            'UPDATE users SET role = ?, is_active = ? WHERE id = ? AND garage_id = ?'
        );
        $stmt->execute([
            $values['role'],
            $values['is_active'],
            (int) $manager['id'],
            $garageId,
        ]);

        if ($password !== '') {
            $stmt = db()->prepare('UPDATE users SET password_hash = ? WHERE id = ? AND garage_id = ?');
            $stmt->execute([password_hash($password, PASSWORD_DEFAULT), (int) $manager['id'], $garageId]);
        }

        if ($values['role'] === 'manager') {
            flash('success', 'Manager account updated.');
        } else {
            flash('success', 'Manager role lowered. This garage now has no Garage Manager.');
        }
        redirect('/admin/garage.php?id=' . $garageId);
    }

    flash('error', 'Please check the highlighted fields and try again.');
}

render_admin_header('Manage manager account', 'admin');
?>
<a class="back-link" href="/admin/garage.php?id=<?= $garageId ?>"><?= icon('arrow-left', 15) ?> Back to <?= data_text($garage['name']) ?></a>
<?php page_heading(
    'Manage manager account',
    'Reset this garage manager’s password or lower their role. The current password is not required.'
); ?>

<?php if (!$manager): ?>
    <div class="card">
        <div class="empty-state empty-state-lg">
            <span class="empty-icon"><?= icon('users', 28) ?></span>
            <h2>This garage has no manager account</h2>
            <p>The manager account may have been lowered to Technician or Labor. The administrator workspace is still available for this garage.</p>
            <div class="empty-actions">
                <a class="btn btn-secondary" href="/admin/garage.php?id=<?= $garageId ?>"><?= icon('arrow-left', 16) ?> Back to garage</a>
                <?php render_open_workspace_form($garageId, 'btn btn-primary', 'Open workspace'); ?>
            </div>
        </div>
    </div>
<?php else: ?>
    <div class="card form-card" style="max-width: 860px;">
        <div class="card-body" style="padding-bottom: 0;">
            <div class="mini-item" style="padding: 0; border: 0;">
                <span class="avatar"><?= data_text(initials((string) $manager['name'])) ?></span>
                <span class="mini-body">
                    <span class="mini-title"><?= data_text($manager['name']) ?></span>
                    <span class="mini-sub"><?= e($manager['email']) ?></span>
                </span>
                <span class="mini-side"><?= role_badge((string) $manager['role']) ?></span>
            </div>
            <?php if (empty($manager['email_verified_at'])): ?>
                <div class="flash flash-warning" role="status" style="margin-top: 14px;">
                    <span class="flash-icon"><?= icon('alert', 18) ?></span>
                    <span class="flash-text">This manager’s email address is not verified yet. They will need to verify it before signing in.</span>
                </div>
            <?php endif; ?>
        </div>
        <form method="post" action="/admin/manager.php?id=<?= $garageId ?>">
            <?= csrf_field() ?>
            <div class="form-section">
                <div class="form-section-title"><?= icon('key', 15) ?> Access and password</div>
                <div class="form-grid">
                    <div class="form-field">
                        <label for="role">Role <span class="required">*</span></label>
                        <select id="role" name="role" required<?= isset($errors['role']) ? ' class="is-invalid"' : '' ?>>
                            <?php foreach ($roleOptions as $roleKey => $roleName): ?>
                                <option value="<?= e($roleKey) ?>"<?= $values['role'] === $roleKey ? ' selected' : '' ?>><?= e($roleName) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (isset($errors['role'])): ?><div class="field-error"><?= e($errors['role']) ?></div><?php endif; ?>
                        <div class="form-hint">Lowering the role removes Garage Manager access from this account. The garage will then have no manager account.</div>
                    </div>
                    <div class="form-field">
                        <label>Account status</label>
                        <label class="checkbox-line" for="is_active">
                            <input id="is_active" name="is_active" type="checkbox" value="1"<?= (int) $values['is_active'] === 1 ? ' checked' : '' ?>>
                            Active — allow this person to sign in
                        </label>
                        <div class="form-hint">Uncheck to stop access without deleting the account.</div>
                    </div>
                    <div class="form-field">
                        <label for="password">New password <span class="optional">optional</span></label>
                        <input id="password" name="password" type="password" autocomplete="new-password"<?= isset($errors['password']) ? ' class="is-invalid"' : '' ?>>
                        <?php if (isset($errors['password'])): ?><div class="field-error"><?= e($errors['password']) ?></div><?php endif; ?>
                        <div class="form-hint">8+ characters with a letter and a number. Administrators do not need the old password. Leave blank to keep the current password.</div>
                    </div>
                    <div class="form-field">
                        <label for="password_confirm">Confirm new password <span class="optional">optional</span></label>
                        <input id="password_confirm" name="password_confirm" type="password" autocomplete="new-password"<?= isset($errors['password_confirm']) ? ' class="is-invalid"' : '' ?>>
                        <?php if (isset($errors['password_confirm'])): ?><div class="field-error"><?= e($errors['password_confirm']) ?></div><?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="form-actions">
                <button class="btn btn-primary" type="submit"><?= icon('check', 17) ?> Save changes</button>
                <a class="btn btn-secondary" href="/admin/garage.php?id=<?= $garageId ?>">Cancel</a>
            </div>
        </form>
    </div>
<?php endif; ?>

<?php
render_admin_footer();
