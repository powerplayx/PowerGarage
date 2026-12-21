#!/usr/bin/env php
<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| PowerGarage v1 (single garage) -> v2 (multi garage) migration
|--------------------------------------------------------------------------
| Run from the project root:
|
|     php database/migrate_v2.php
|
| The script preserves all existing customers, vehicles, orders, items,
| payments and settings. The existing data is assigned to garage #1, which
| receives a manager account. A platform administrator account is created.
|
| Always make a database backup first. The script is safe to run again: it
| skips objects that already exist and does not overwrite existing accounts.
*/

require __DIR__ . '/../config.php';

$dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', PG_DB_HOST, PG_DB_PORT, PG_DB_NAME);

try {
    $pdo = new PDO($dsn, PG_DB_USER, PG_DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    fwrite(STDERR, "Cannot connect to MariaDB: " . $e->getMessage() . PHP_EOL);
    exit(1);
}

function out(string $message): void
{
    echo $message . PHP_EOL;
}

function tableExists(PDO $pdo, string $table): bool
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
    $stmt->execute([$table]);
    return (int) $stmt->fetchColumn() > 0;
}

function columnExists(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $stmt->execute([$table, $column]);
    return (int) $stmt->fetchColumn() > 0;
}

function columnDefault(PDO $pdo, string $table, string $column): ?string
{
    $stmt = $pdo->prepare('SELECT COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $stmt->execute([$table, $column]);
    $value = $stmt->fetchColumn();
    return $value === false ? null : ($value === null ? null : (string) $value);
}

function indexExists(PDO $pdo, string $table, string $index): bool
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?');
    $stmt->execute([$table, $index]);
    return (int) $stmt->fetchColumn() > 0;
}

function constraintExists(PDO $pdo, string $table, string $constraint): bool
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = ?');
    $stmt->execute([$table, $constraint]);
    return (int) $stmt->fetchColumn() > 0;
}

/**
 * @return array<int, string>
 */
function primaryKeyColumns(PDO $pdo, string $table): array
{
    $stmt = $pdo->prepare(
        "SELECT COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = 'PRIMARY'
         ORDER BY ORDINAL_POSITION"
    );
    $stmt->execute([$table]);
    return array_map(static fn (array $row): string => (string) $row['COLUMN_NAME'], $stmt->fetchAll());
}

function addGarageColumn(PDO $pdo, string $table): void
{
    if (!tableExists($pdo, $table)) {
        out("Skip {$table}: table not found.");
        return;
    }

    if (!columnExists($pdo, $table, 'garage_id')) {
        out("Add garage_id to {$table}.");
        $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN garage_id INT UNSIGNED NOT NULL DEFAULT 1 AFTER id");
    }

    $pdo->exec("UPDATE `{$table}` SET garage_id = 1 WHERE garage_id IS NULL OR garage_id = 0");

    if (columnDefault($pdo, $table, 'garage_id') !== null) {
        out("Remove temporary default from {$table}.garage_id.");
        $pdo->exec("ALTER TABLE `{$table}` ALTER COLUMN garage_id DROP DEFAULT");
    }

    if (!indexExists($pdo, $table, "idx_{$table}_garage")) {
        out("Add garage index to {$table}.");
        $pdo->exec("ALTER TABLE `{$table}` ADD KEY `idx_{$table}_garage` (garage_id)");
    }

    $constraint = "fk_{$table}_garage";
    if (!constraintExists($pdo, $table, $constraint)) {
        out("Add garage foreign key to {$table}.");
        $pdo->exec("ALTER TABLE `{$table}` ADD CONSTRAINT `{$constraint}` FOREIGN KEY (garage_id) REFERENCES garages (id) ON UPDATE CASCADE ON DELETE RESTRICT");
    }
}

out('PowerGarage v1 -> v2 migration');
out('Database: ' . PG_DB_NAME . ' @ ' . PG_DB_HOST);
out('');

if (!tableExists($pdo, 'orders') || !tableExists($pdo, 'settings') || !tableExists($pdo, 'customers')) {
    fwrite(STDERR, "This does not look like a PowerGarage database (orders/settings/customers are missing)." . PHP_EOL);
    exit(1);
}

/* ----------------------------------------------------------------------
| New tables
| ---------------------------------------------------------------------- */

out('Creating multi-garage tables if needed...');

$pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS garages (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name         VARCHAR(150) NOT NULL,
  phone        VARCHAR(50)  NOT NULL DEFAULT '',
  email        VARCHAR(190) NOT NULL DEFAULT '',
  address      TEXT         NULL,
  verified_at  DATETIME     NULL,
  expires_at   DATE         NULL,
  created_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_garages_verified (verified_at),
  KEY idx_garages_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

$pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS users (
  id                       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  garage_id                INT UNSIGNED NULL,
  name                     VARCHAR(150) NOT NULL,
  email                    VARCHAR(190) NOT NULL,
  password_hash            VARCHAR(255) NOT NULL,
  role                     ENUM('administrator','manager','technician','labor') NOT NULL,
  is_active                TINYINT(1)   NOT NULL DEFAULT 1,
  email_verified_at        DATETIME     NULL,
  verification_code_hash   VARCHAR(255) NULL,
  verification_expires_at  DATETIME     NULL,
  verification_sent_at     DATETIME     NULL,
  verification_attempts    TINYINT UNSIGNED NOT NULL DEFAULT 0,
  created_at               TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at               TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email),
  KEY idx_users_garage_role (garage_id, role),
  KEY idx_users_role_active (role, is_active),
  CONSTRAINT fk_users_garage FOREIGN KEY (garage_id)
    REFERENCES garages (id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

$pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS garage_bills (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  garage_id      INT UNSIGNED NOT NULL,
  expires_on     DATE         NOT NULL,
  file_path      VARCHAR(255) NOT NULL,
  original_name  VARCHAR(255) NOT NULL,
  mime_type      VARCHAR(100) NOT NULL,
  file_size      INT UNSIGNED NOT NULL,
  file_sha256    CHAR(64)     NOT NULL,
  note           VARCHAR(500) NOT NULL DEFAULT '',
  uploaded_by    INT UNSIGNED NOT NULL,
  created_at     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_bills_garage (garage_id),
  KEY idx_bills_created (created_at),
  CONSTRAINT fk_bills_garage FOREIGN KEY (garage_id)
    REFERENCES garages (id) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_bills_uploaded_by FOREIGN KEY (uploaded_by)
    REFERENCES users (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

$pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS email_log (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  recipient   VARCHAR(500) NOT NULL,
  subject     VARCHAR(255) NOT NULL,
  body        MEDIUMTEXT   NOT NULL,
  mail_driver VARCHAR(20)  NOT NULL,
  status      ENUM('sent','logged','failed') NOT NULL,
  error       TEXT         NULL,
  created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_email_created (created_at),
  KEY idx_email_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

/* ----------------------------------------------------------------------
| Default garage
| ---------------------------------------------------------------------- */

$oldSettings = [];
foreach ($pdo->query('SELECT skey, svalue FROM settings')->fetchAll() as $row) {
    $oldSettings[$row['skey']] = (string) $row['svalue'];
}

$garageCount = (int) $pdo->query('SELECT COUNT(*) FROM garages')->fetchColumn();
$garageId = 1;

$trialDays = max(0, PG_TRIAL_DAYS);

if ($garageCount === 0) {
    out('Create default garage #1 from the existing single-garage settings.');
    $stmt = $pdo->prepare(
        "INSERT INTO garages (id, name, phone, email, address, verified_at, expires_at)
         VALUES (1, ?, ?, ?, ?, NOW(), DATE_ADD(CURDATE(), INTERVAL {$trialDays} DAY))"
    );
    $stmt->execute([
        $oldSettings['business_name'] ?? 'PowerGarage',
        $oldSettings['business_phone'] ?? '',
        $oldSettings['business_email'] ?? '',
        $oldSettings['business_address'] ?? '',
    ]);
} else {
    $existingGarageId = (int) $pdo->query('SELECT MIN(id) FROM garages')->fetchColumn();
    $garageId = $existingGarageId > 0 ? $existingGarageId : 1;
    $pdo->exec("UPDATE garages SET verified_at = COALESCE(verified_at, NOW()), expires_at = COALESCE(expires_at, DATE_ADD(CURDATE(), INTERVAL {$trialDays} DAY)) WHERE id = {$garageId}");
}

/* ----------------------------------------------------------------------
| Add garage_id to existing tables
| ---------------------------------------------------------------------- */

foreach (['customers', 'vehicles', 'orders'] as $table) {
    addGarageColumn($pdo, $table);
}

if (!columnExists($pdo, 'settings', 'garage_id')) {
    out('Add garage_id to settings.');
    $pdo->exec('ALTER TABLE settings ADD COLUMN garage_id INT UNSIGNED NOT NULL DEFAULT 1 FIRST');
}
$pdo->exec("UPDATE settings SET garage_id = {$garageId} WHERE garage_id IS NULL OR garage_id = 0");
if (columnDefault($pdo, 'settings', 'garage_id') !== null) {
    out('Remove temporary default from settings.garage_id.');
    $pdo->exec('ALTER TABLE settings ALTER COLUMN garage_id DROP DEFAULT');
}

$settingsPk = primaryKeyColumns($pdo, 'settings');
if ($settingsPk !== ['garage_id', 'skey']) {
    out('Rebuild settings primary key (garage_id, skey).');
    $pdo->exec('ALTER TABLE settings DROP PRIMARY KEY, ADD PRIMARY KEY (garage_id, skey)');
}
if (!constraintExists($pdo, 'settings', 'fk_settings_garage')) {
    out('Add garage foreign key to settings.');
    $pdo->exec('ALTER TABLE settings ADD CONSTRAINT fk_settings_garage FOREIGN KEY (garage_id) REFERENCES garages (id) ON UPDATE CASCADE ON DELETE CASCADE');
}

/* ----------------------------------------------------------------------
| Order numbers are unique per garage now
| ---------------------------------------------------------------------- */

if (indexExists($pdo, 'orders', 'uq_orders_order_no')) {
    out('Drop the old global order-number unique index.');
    $pdo->exec('ALTER TABLE orders DROP INDEX uq_orders_order_no');
}
if (!indexExists($pdo, 'orders', 'uq_orders_garage_order_no')) {
    out('Add per-garage order-number unique index.');
    $pdo->exec('ALTER TABLE orders ADD UNIQUE KEY uq_orders_garage_order_no (garage_id, order_no)');
}

/* ----------------------------------------------------------------------
| Seed accounts
| ---------------------------------------------------------------------- */

$garageName = (string) ($pdo->query("SELECT name FROM garages WHERE id = {$garageId}")->fetchColumn() ?: 'PowerGarage');
$managerEmail = 'manager@powergarage.local';
$adminEmail = 'admin@powergarage.local';

$emailExists = static function (PDO $pdo, string $email): bool {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = ?');
    $stmt->execute([$email]);
    return (int) $stmt->fetchColumn() > 0;
};

if (!$emailExists($pdo, $adminEmail)) {
    out('Create the default administrator account.');
    $stmt = $pdo->prepare(
        'INSERT INTO users (garage_id, name, email, password_hash, role, is_active, email_verified_at)
         VALUES (NULL, ?, ?, ?, ?, 1, NOW())'
    );
    $stmt->execute([
        $garageName . ' Administrator',
        $adminEmail,
        password_hash('Admin@12345', PASSWORD_DEFAULT),
        'administrator',
    ]);
}

if (!$emailExists($pdo, $managerEmail)) {
    out('Create the manager account for the existing garage.');
    $stmt = $pdo->prepare(
        'INSERT INTO users (garage_id, name, email, password_hash, role, is_active, email_verified_at)
         VALUES (?, ?, ?, ?, ?, 1, NOW())'
    );
    $stmt->execute([
        $garageId,
        $garageName . ' Manager',
        $managerEmail,
        password_hash('Manager@12345', PASSWORD_DEFAULT),
        'manager',
    ]);
}

// Keep the garage contact card in sync with the existing invoice settings.
$settingsStmt = $pdo->prepare('SELECT skey, svalue FROM settings WHERE garage_id = ?');
$settingsStmt->execute([$garageId]);
$garageSettings = [];
foreach ($settingsStmt->fetchAll() as $row) {
    $garageSettings[$row['skey']] = (string) $row['svalue'];
}

$stmt = $pdo->prepare(
    'UPDATE garages
     SET name = COALESCE(NULLIF(?, \'\'), name),
         phone = COALESCE(NULLIF(?, \'\'), phone),
         email = COALESCE(NULLIF(?, \'\'), NULLIF(email, \'\'), ?),
         address = COALESCE(NULLIF(?, \'\'), address)
     WHERE id = ?'
);
$stmt->execute([
    $garageSettings['business_name'] ?? '',
    $garageSettings['business_phone'] ?? '',
    $garageSettings['business_email'] ?? '',
    $managerEmail,
    $garageSettings['business_address'] ?? '',
    $garageId,
]);

out('');
out('Migration complete.');
out('  Garage #' . $garageId . ': ' . $garageName);
out('  Manager login:   ' . $managerEmail . ' / Manager@12345');
out('  Administrator:   ' . $adminEmail . ' / Admin@12345');
out('  Change both passwords from the Account page after signing in.');
out('');
out('Record counts:');
foreach (['garages', 'users', 'customers', 'vehicles', 'orders', 'order_items', 'payments', 'settings'] as $table) {
    $count = (int) $pdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn();
    out(sprintf('  %-12s %d', $table, $count));
}
