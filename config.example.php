<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| PowerGarage configuration
|--------------------------------------------------------------------------
| Copy this file to config.php and adjust the database credentials. The real
| config.php is ignored by Git so local/mail secrets are not committed.
| Environment variables can be used to override these values without editing
| the file. See README.md for the full list (database, server, trial and mail).
*/

define('PG_APP_NAME', 'PowerGarage');
define('PG_TIMEZONE', 'Asia/Bangkok');

define('PG_DB_HOST', getenv('PG_DB_HOST') ?: 'localhost');
define('PG_DB_PORT', getenv('PG_DB_PORT') ?: '3306');
define('PG_DB_NAME', getenv('PG_DB_NAME') ?: 'PowerGarage');
define('PG_DB_USER', getenv('PG_DB_USER') ?: 'your_db_user');
define('PG_DB_PASS', getenv('PG_DB_PASS') !== false ? (string) getenv('PG_DB_PASS') : 'your_db_password');

define('PG_SERVER_HOST', getenv('PG_SERVER_HOST') ?: '127.0.0.1');
define('PG_SERVER_PORT', getenv('PG_PORT') ?: '8090');

// URL path prefix where the app is mounted. For example /PowerGarage when the
// web server exposes the project as https://example.com/PowerGarage/.
// Set PG_BASE_PATH explicitly, or leave it empty to detect it from the request.
if (!defined('PG_BASE_PATH')) {
    $pgBasePath = getenv('PG_BASE_PATH');
    $pgBasePath = $pgBasePath !== false ? trim((string) $pgBasePath) : '';

    if ($pgBasePath === '' && PHP_SAPI !== 'cli') {
        $pgPublicRoot = realpath(__DIR__ . '/public');
        $pgScriptFile = isset($_SERVER['SCRIPT_FILENAME']) ? realpath((string) $_SERVER['SCRIPT_FILENAME']) : false;
        $pgScriptName = isset($_SERVER['SCRIPT_NAME']) ? str_replace('\\', '/', (string) $_SERVER['SCRIPT_NAME']) : '';

        if ($pgPublicRoot !== false && $pgScriptFile !== false && $pgScriptName !== '') {
            $pgPublicRoot = str_replace('\\', '/', $pgPublicRoot);
            $pgScriptFile = str_replace('\\', '/', $pgScriptFile);
            if (str_starts_with($pgScriptFile, $pgPublicRoot . '/')) {
                $pgRelative = substr($pgScriptFile, strlen($pgPublicRoot) + 1);
                $pgSuffix = '/' . $pgRelative;
                if (str_ends_with($pgScriptName, $pgSuffix)) {
                    $pgBasePath = substr($pgScriptName, 0, -strlen($pgSuffix));
                }
            }
        }
    }

    $pgBasePath = '/' . trim(str_replace('\\', '/', $pgBasePath), '/');
    define('PG_BASE_PATH', $pgBasePath === '/' ? '' : $pgBasePath);
}

// Public base URL used in account emails. Include the subpath when the app is
// mounted below the domain root, e.g. https://example.com/PowerGarage.
// When empty it is derived from the request (including PG_BASE_PATH).
define('PG_APP_URL', rtrim((string) (getenv('PG_APP_URL') ?: ''), '/'));

// New garages receive a trial of this many days after email verification.
define('PG_TRIAL_DAYS', max(0, (int) (getenv('PG_TRIAL_DAYS') !== false ? getenv('PG_TRIAL_DAYS') : 30)));
define('PG_EXPIRY_WARNING_DAYS', 7);

// Uploaded subscription bills are kept outside the public document root.
define('PG_STORAGE_DIR', __DIR__ . '/storage');
define('PG_BILL_MAX_BYTES', 5 * 1024 * 1024);
define('PG_LOGO_MAX_BYTES', 2 * 1024 * 1024);

// Email transport. "log" stores mail in the administrator email log; "smtp" delivers it.
define('PG_MAIL_DRIVER', strtolower((string) (getenv('PG_MAIL_DRIVER') ?: 'log')));
define('PG_SMTP_HOST', (string) (getenv('PG_SMTP_HOST') ?: ''));
define('PG_SMTP_PORT', (int) (getenv('PG_SMTP_PORT') ?: 587));
define('PG_SMTP_USERNAME', (string) (getenv('PG_SMTP_USERNAME') ?: ''));
define('PG_SMTP_PASSWORD', (string) (getenv('PG_SMTP_PASSWORD') ?: ''));
define('PG_SMTP_ENCRYPTION', strtolower((string) (getenv('PG_SMTP_ENCRYPTION') ?: 'tls')));
define('PG_SMTP_VERIFY_PEER', filter_var(getenv('PG_SMTP_VERIFY_PEER') ?: 'true', FILTER_VALIDATE_BOOLEAN));
define('PG_MAIL_FROM', (string) (getenv('PG_MAIL_FROM') ?: 'no-reply@example.com'));
define('PG_MAIL_FROM_NAME', (string) (getenv('PG_MAIL_FROM_NAME') ?: 'PowerGarage'));

// If set, new-garage notifications go to this address instead of administrator accounts.
define('PG_ADMIN_EMAIL', trim((string) (getenv('PG_ADMIN_EMAIL') ?: '')));
