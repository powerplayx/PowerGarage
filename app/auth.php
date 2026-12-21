<?php
declare(strict_types=1);

/* -------------------------------------------------------------------------
| Signed-in user and garage context
| ---------------------------------------------------------------------- */

/**
 * Read the signed-in user once per request.
 */
function current_user(bool $reload = false): ?array
{
    static $loaded = false;
    static $user = null;

    if ($reload) {
        $loaded = false;
        $user = null;
    }

    if ($loaded) {
        return $user;
    }
    $loaded = true;

    if (empty($_SESSION['user_id'])) {
        $user = null;
        return null;
    }

    $stmt = db()->prepare('SELECT * FROM users WHERE id = ?');
    $stmt->execute([(int) $_SESSION['user_id']]);
    $row = $stmt->fetch();

    if (!$row || !(int) $row['is_active']) {
        unset($_SESSION['user_id']);
        $user = null;
        return null;
    }

    $user = $row;
    return $user;
}

/**
 * The garage for the signed-in tenant user, or null for an administrator.
 */
function current_garage(bool $reload = false): ?array
{
    static $loaded = false;
    static $garage = null;

    if ($reload) {
        $loaded = false;
        $garage = null;
    }

    if ($loaded) {
        return $garage;
    }
    $loaded = true;

    $user = current_user();
    if (!$user) {
        $garage = null;
        return null;
    }

    // An administrator can open any garage workspace. The selected garage is
    // kept in the session; managers and staff always use their own garage.
    if (is_admin($user)) {
        $adminGarageId = (int) ($_SESSION['admin_garage_id'] ?? 0);
        if ($adminGarageId <= 0) {
            $garage = null;
            return null;
        }
        $stmt = db()->prepare('SELECT * FROM garages WHERE id = ?');
        $stmt->execute([$adminGarageId]);
        $garage = $stmt->fetch() ?: null;
        return $garage;
    }

    if (empty($user['garage_id'])) {
        $garage = null;
        return null;
    }

    $stmt = db()->prepare('SELECT * FROM garages WHERE id = ?');
    $stmt->execute([(int) $user['garage_id']]);
    $garage = $stmt->fetch() ?: null;
    return $garage;
}

function current_garage_id(): int
{
    $garage = current_garage();
    return $garage ? (int) $garage['id'] : 0;
}

/**
 * The current tenant garage id. Throws when called with no garage context.
 */
function tenant_garage_id(): int
{
    $id = current_garage_id();
    if ($id <= 0) {
        throw new RuntimeException('No garage context is available for this request.');
    }
    return $id;
}

function garage_by_id(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM garages WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/* -------------------------------------------------------------------------
| Roles and permissions
| ---------------------------------------------------------------------- */

function is_admin(?array $user = null): bool
{
    $user = $user ?? current_user();
    return $user !== null && $user['role'] === 'administrator';
}

function is_manager(?array $user = null): bool
{
    $user = $user ?? current_user();
    return $user !== null && $user['role'] === 'manager';
}

function is_technician(?array $user = null): bool
{
    $user = $user ?? current_user();
    return $user !== null && $user['role'] === 'technician';
}

function is_labor(?array $user = null): bool
{
    $user = $user ?? current_user();
    return $user !== null && $user['role'] === 'labor';
}

function role_label(string $role): string
{
    return [
        'administrator' => 'Administrator',
        'manager' => 'Garage Manager',
        'technician' => 'Technician',
        'labor' => 'Labor',
    ][$role] ?? ucfirst($role);
}

function role_badge(string $role): string
{
    $classes = [
        'administrator' => 'badge-purple',
        'manager' => 'badge-amber',
        'technician' => 'badge-blue',
        'labor' => 'badge-teal',
    ];
    $class = $classes[$role] ?? 'badge-neutral';
    return '<span class="badge ' . e($class) . '">' . e(role_label($role)) . '</span>';
}

/**
 * Managers and technicians can create/edit customers, vehicles and orders.
 */
function can_manage_operations(?array $user = null): bool
{
    $user = $user ?? current_user();
    return $user !== null && ($user['role'] === 'administrator' || in_array($user['role'], ['manager', 'technician'], true));
}

function can_manage_team(?array $user = null): bool
{
    $user = $user ?? current_user();
    return $user !== null && in_array($user['role'], ['administrator', 'manager'], true);
}

function can_manage_settings(?array $user = null): bool
{
    return can_manage_team($user);
}

function can_manage_payments(?array $user = null): bool
{
    $user = $user ?? current_user();
    return $user !== null && in_array($user['role'], ['administrator', 'manager'], true);
}

function can_delete_records(?array $user = null): bool
{
    return can_manage_team($user);
}

/**
 * All garage users can update a job status and work notes.
 */
function can_update_job(?array $user = null): bool
{
    $user = $user ?? current_user();
    return $user !== null && in_array($user['role'], ['administrator', 'manager', 'technician', 'labor'], true);
}

function home_path_for_user(array $user): string
{
    return $user['role'] === 'administrator' ? '/admin/' : '/';
}

/* -------------------------------------------------------------------------
| Access guards
| ---------------------------------------------------------------------- */

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        flash('info', 'Please sign in to continue.');
        redirect('/login.php');
    }
    return $user;
}

/**
 * Require a garage user. Expired garages are redirected to billing/expired.
 * Pass true on the billing and account pages so they remain reachable.
 */
function require_tenant_user(bool $allowExpired = false): array
{
    $user = require_login();

    // Administrators can open any garage workspace from the admin console.
    // They bypass the subscription lock so they can still inspect or repair it.
    if ($user['role'] === 'administrator') {
        if (!current_garage()) {
            unset($_SESSION['admin_garage_id']);
            flash('info', 'Choose a garage in the admin console, then click Open.');
            redirect('/admin/');
        }
        return $user;
    }

    $garage = current_garage();
    if (!$garage) {
        unset($_SESSION['user_id']);
        flash('error', 'Your garage could not be found. Please contact the administrator.');
        redirect('/login.php');
    }

    if (!$allowExpired && garage_is_expired($garage)) {
        flash('warning', 'Your garage subscription has expired. The administrator must confirm a new expiry date before workshop records can be used.');
        if ($user['role'] === 'manager') {
            redirect('/billing.php');
        }
        redirect('/expired.php');
    }

    return $user;
}

function require_admin(): array
{
    $user = require_login();
    if ($user['role'] !== 'administrator') {
        flash('error', 'Administrator access is required for that page.');
        redirect('/');
    }
    return $user;
}

function require_manager(): array
{
    $user = require_tenant_user();
    if (!is_manager($user) && !is_admin($user)) {
        flash('error', 'Only the garage manager can open that page.');
        redirect('/');
    }
    return $user;
}

/**
 * Present a helpful redirect (rather than a dead end) when a role cannot act.
 */
function deny_permission(string $message = 'You do not have permission to do that.'): never
{
    $user = current_user();
    flash('error', $message);
    redirect($user ? home_path_for_user($user) : '/login.php');
}

function require_permission(string $permission): void
{
    $allowed = match ($permission) {
        'manage_operations' => can_manage_operations(),
        'manage_team' => can_manage_team(),
        'manage_settings' => can_manage_settings(),
        'manage_payments' => can_manage_payments(),
        'delete_records' => can_delete_records(),
        'update_job' => can_update_job(),
        default => false,
    };

    if (!$allowed) {
        deny_permission();
    }
}

/* -------------------------------------------------------------------------
| Garage subscription status
| ---------------------------------------------------------------------- */

function garage_is_expired(array $garage): bool
{
    if (empty($garage['expires_at'])) {
        return false;
    }
    return (string) $garage['expires_at'] < date('Y-m-d');
}

/**
 * @return array{key:string,label:string,class:string,days_left:?int}
 */
function garage_status(array $garage): array
{
    if (empty($garage['verified_at'])) {
        return ['key' => 'pending', 'label' => 'Pending verification', 'class' => 'badge-neutral', 'days_left' => null];
    }
    if (empty($garage['expires_at'])) {
        return ['key' => 'unset', 'label' => 'No expiry set', 'class' => 'badge-amber', 'days_left' => null];
    }

    $today = new DateTimeImmutable('today');
    $expiry = new DateTimeImmutable((string) $garage['expires_at']);
    $days = (int) $today->diff($expiry)->format('%r%a');

    if ($days < 0) {
        return ['key' => 'expired', 'label' => 'Expired', 'class' => 'badge-red', 'days_left' => $days];
    }
    if ($days <= PG_EXPIRY_WARNING_DAYS) {
        return ['key' => 'expiring', 'label' => $days === 0 ? 'Expires today' : 'Expiring soon', 'class' => 'badge-amber', 'days_left' => $days];
    }

    return ['key' => 'active', 'label' => 'Active', 'class' => 'badge-green', 'days_left' => $days];
}

function garage_status_badge(array $garage): string
{
    $status = garage_status($garage);
    return '<span class="badge ' . e($status['class']) . '">' . e($status['label']) . '</span>';
}

function garage_days_label(array $garage): string
{
    $status = garage_status($garage);
    if ($status['days_left'] === null) {
        return $status['label'];
    }
    $days = (int) $status['days_left'];
    if ($days < 0) {
        return abs($days) . ' ' . (abs($days) === 1 ? 'day' : 'days') . ' overdue';
    }
    if ($days === 0) {
        return 'Expires today';
    }
    return $days . ' ' . ($days === 1 ? 'day' : 'days') . ' remaining';
}

/* -------------------------------------------------------------------------
| Session start/end
| ---------------------------------------------------------------------- */

function auth_login(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
}

function auth_logout(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'] ?? '/', $params['domain'] ?? '', (bool) ($params['secure'] ?? false), (bool) ($params['httponly'] ?? true));
    }
    session_destroy();
}

function normalize_email(string $email): string
{
    return strtolower(trim($email));
}

function valid_email(string $email): bool
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Password policy for new accounts and password changes.
 *
 * @return array<int, string>
 */
function password_policy_errors(string $password): array
{
    $errors = [];
    if (strlen($password) < 8) {
        $errors[] = 'Use at least 8 characters.';
    }
    if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
        $errors[] = 'Include at least one letter and one number.';
    }
    return $errors;
}

/**
 * Generate and store a fresh verification code for a manager account.
 *
 * @return array{code:string, expires_at:string}
 */
function issue_manager_verification_code(int $userId): array
{
    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $expiresAt = date('Y-m-d H:i:s', time() + 30 * 60);

    $stmt = db()->prepare(
        'UPDATE users
         SET verification_code_hash = ?, verification_expires_at = ?, verification_sent_at = NOW(), verification_attempts = 0
         WHERE id = ? AND role = \'manager\''
    );
    $stmt->execute([password_hash($code, PASSWORD_DEFAULT), $expiresAt, $userId]);

    return ['code' => $code, 'expires_at' => $expiresAt];
}

function manager_verification_pending(string $email): ?array
{
    $stmt = db()->prepare(
        "SELECT * FROM users WHERE email = ? AND role = 'manager' AND email_verified_at IS NULL"
    );
    $stmt->execute([normalize_email($email)]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Recipient list for new-garage notifications.
 *
 * @return array<int, string>
 */
function admin_notification_recipients(): array
{
    if (PG_ADMIN_EMAIL !== '' && valid_email(PG_ADMIN_EMAIL)) {
        return [normalize_email(PG_ADMIN_EMAIL)];
    }

    $stmt = db()->query("SELECT email FROM users WHERE role = 'administrator' AND is_active = 1 AND email_verified_at IS NOT NULL ORDER BY id");
    $emails = [];
    foreach ($stmt->fetchAll() as $row) {
        $email = normalize_email((string) $row['email']);
        if (valid_email($email)) {
            $emails[$email] = true;
        }
    }
    return array_keys($emails);
}
