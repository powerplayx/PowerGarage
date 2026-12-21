<?php
declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';
require_manager();

$garageId = tenant_garage_id();
$id = request_id();
$isEdit = $id > 0;
$member = null;

$roleOptions = ['technician' => 'Technician', 'labor' => 'Labor'];

if ($isEdit) {
    $member = fetch_one(
        "SELECT * FROM users WHERE id = ? AND garage_id = ? AND role IN ('technician', 'labor')",
        [$id, $garageId]
    );
    if (!$member) {
        abort_not_found('Team member not found', 'This team member does not exist or does not belong to your garage.');
    }
}

$values = [
    'name' => $member['name'] ?? '',
    'email' => $member['email'] ?? '',
    'role' => $member['role'] ?? 'technician',
    'is_active' => $member ? (int) $member['is_active'] : 1,
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $values = [
        'name' => clean_text(post_str('name'), 150),
        'email' => normalize_email(post_str('email')),
        'role' => post_str('role', 'technician'),
        'is_active' => isset($_POST['is_active']) ? 1 : 0,
    ];
    $password = post_str('password');
    $passwordConfirm = post_str('password_confirm');

    if ($values['name'] === '') {
        $errors['name'] = 'Enter the team member’s name.';
    }
    if ($values['email'] === '' || !valid_email($values['email'])) {
        $errors['email'] = 'Enter a valid email address.';
    } else {
        $stmt = db()->prepare('SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?');
        $stmt->execute([$values['email'], $id]);
        if ((int) $stmt->fetchColumn() > 0) {
            $errors['email'] = 'That email address is already used by another account.';
        }
    }
    if (!array_key_exists($values['role'], $roleOptions)) {
        $errors['role'] = 'Choose Technician or Labor.';
    }

    if (!$isEdit || $password !== '') {
        foreach (password_policy_errors($password) as $passwordError) {
            $errors['password'] = $passwordError;
        }
        if ($password !== $passwordConfirm) {
            $errors['password_confirm'] = 'The passwords do not match.';
        }
    }

    if (!$errors) {
        if ($isEdit) {
            $stmt = db()->prepare(
                'UPDATE users SET name = ?, email = ?, role = ?, is_active = ?, email_verified_at = COALESCE(email_verified_at, NOW())
                 WHERE id = ? AND garage_id = ?'
            );
            $stmt->execute([
                $values['name'],
                $values['email'],
                $values['role'],
                $values['is_active'],
                $id,
                $garageId,
            ]);

            if ($password !== '') {
                $stmt = db()->prepare('UPDATE users SET password_hash = ? WHERE id = ? AND garage_id = ?');
                $stmt->execute([password_hash($password, PASSWORD_DEFAULT), $id, $garageId]);
            }

            flash('success', 'Team member updated.');
        } else {
            $stmt = db()->prepare(
                'INSERT INTO users (garage_id, name, email, password_hash, role, is_active, email_verified_at)
                 VALUES (?, ?, ?, ?, ?, ?, NOW())'
            );
            $stmt->execute([
                $garageId,
                $values['name'],
                $values['email'],
                password_hash($password, PASSWORD_DEFAULT),
                $values['role'],
                $values['is_active'],
            ]);
            flash('success', role_label($values['role']) . ' account created. Share the sign-in email and initial password with them.');
        }

        redirect('/team.php');
    }

    flash('error', 'Please check the highlighted fields and try again.');
}

$cancelUrl = '/team.php';

render_header($isEdit ? 'Edit team member' : 'Add team member', 'team');
?>
<a class="back-link" href="/team.php"><?= icon('arrow-left', 15) ?> Back to team</a>
<?php page_heading(
    $isEdit ? 'Edit ' . data_marker($member['name']) : 'Add team member',
    $isEdit ? 'Update this team member’s details, role, status or password.' : 'Create a Technician or Labor account. The account can sign in immediately; no email verification is required for manager-created staff.'
); ?>

<div class="card form-card" style="max-width: 860px;">
    <form method="post" action="/user_form.php<?= $isEdit ? '?id=' . $id : '' ?>">
        <?= csrf_field() ?>
        <div class="form-section">
            <div class="form-section-title"><?= icon('users', 15) ?> Team member</div>
            <div class="form-grid">
                <div class="form-field">
                    <label for="name">Full name <span class="required">*</span></label>
                    <input id="name" name="name" type="text" value="<?= data_text($values['name']) ?>" maxlength="150" required autocomplete="name"<?= isset($errors['name']) ? ' class="is-invalid"' : '' ?>>
                    <?php if (isset($errors['name'])): ?><div class="field-error"><?= data_text($errors['name']) ?></div><?php endif; ?>
                </div>
                <div class="form-field">
                    <label for="email">Email address <span class="required">*</span></label>
                    <input id="email" name="email" type="email" value="<?= e($values['email']) ?>" maxlength="190" required autocomplete="email"<?= isset($errors['email']) ? ' class="is-invalid"' : '' ?>>
                    <?php if (isset($errors['email'])): ?><div class="field-error"><?= e($errors['email']) ?></div><?php endif; ?>
                    <div class="form-hint">Used to sign in to this garage.</div>
                </div>
                <div class="form-field">
                    <label for="role">Role <span class="required">*</span></label>
                    <select id="role" name="role"<?= isset($errors['role']) ? ' class="is-invalid"' : '' ?>>
                        <?php foreach ($roleOptions as $roleKey => $roleName): ?>
                            <option value="<?= e($roleKey) ?>"<?= $values['role'] === $roleKey ? ' selected' : '' ?>><?= e($roleName) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['role'])): ?><div class="field-error"><?= e($errors['role']) ?></div><?php endif; ?>
                    <div class="form-hint">Technician can manage repair orders. Labor can view jobs and update status/work notes.</div>
                </div>
                <div class="form-field">
                    <label>Account status</label>
                    <label class="checkbox-line" for="is_active">
                        <input id="is_active" name="is_active" type="checkbox" value="1"<?= (int) $values['is_active'] === 1 ? ' checked' : '' ?>>
                        Active — allow this person to sign in
                    </label>
                    <div class="form-hint">Uncheck to stop access without deleting their account.</div>
                </div>
                <div class="form-field">
                    <label for="password"><?= $isEdit ? 'New password' : 'Initial password' ?> <?= $isEdit ? '<span class="optional">optional</span>' : '<span class="required">*</span>' ?></label>
                    <input id="password" name="password" type="password"<?= $isEdit ? '' : ' required' ?> autocomplete="new-password"<?= isset($errors['password']) ? ' class="is-invalid"' : '' ?>>
                    <?php if (isset($errors['password'])): ?><div class="field-error"><?= e($errors['password']) ?></div><?php endif; ?>
                    <div class="form-hint">8+ characters with a letter and a number.<?= $isEdit ? ' Leave blank to keep the current password.' : '' ?></div>
                </div>
                <div class="form-field">
                    <label for="password_confirm">Confirm password <?= $isEdit ? '<span class="optional">optional</span>' : '<span class="required">*</span>' ?></label>
                    <input id="password_confirm" name="password_confirm" type="password"<?= $isEdit ? '' : ' required' ?> autocomplete="new-password"<?= isset($errors['password_confirm']) ? ' class="is-invalid"' : '' ?>>
                    <?php if (isset($errors['password_confirm'])): ?><div class="field-error"><?= e($errors['password_confirm']) ?></div><?php endif; ?>
                </div>
            </div>
        </div>

        <div class="form-actions">
            <button class="btn btn-primary" type="submit"><?= icon('check', 17) ?> <?= $isEdit ? 'Save changes' : 'Create account' ?></button>
            <a class="btn btn-secondary" href="<?= e($cancelUrl) ?>">Cancel</a>
        </div>
    </form>
</div>

<?php
render_footer();
