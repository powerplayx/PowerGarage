<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';

date_default_timezone_set(PG_TIMEZONE);

if (session_status() !== PHP_SESSION_ACTIVE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    ini_set('session.use_strict_mode', '1');
    session_name('powergarage_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => PG_BASE_PATH !== '' ? PG_BASE_PATH . '/' : '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('X-Frame-Options: SAMEORIGIN');
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/version.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/logo.php';
require_once __DIR__ . '/footer_image.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/layout.php';

if (!headers_sent()) {
    header('Content-Language: ' . current_language());
}

// When the app lives below the domain root, rewrite root-relative HTML links
// (href/src/action) to include the mount path. Downloads opt out above this.
if (PHP_SAPI !== 'cli' && !defined('PG_NO_HTML_REWRITE')
    && (PG_BASE_PATH !== '' || current_language() === 'th')) {
    ob_start('pg_finalize_html');
}
