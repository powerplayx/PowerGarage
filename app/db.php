<?php
declare(strict_types=1);

/**
 * Shared PDO connection to PowerGarage.
 */
function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        PG_DB_HOST,
        PG_DB_PORT,
        PG_DB_NAME
    );

    try {
        $pdo = new PDO($dsn, PG_DB_USER, PG_DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ]);
    } catch (PDOException $e) {
        http_response_code(500);
        header('Content-Type: text/html; charset=UTF-8');
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Database unavailable</title>';
        echo '<style>body{font-family:system-ui,sans-serif;background:#f4f6f9;color:#17202a;padding:40px;line-height:1.6}'
            . 'code{background:#fff;border:1px solid #ddd;border-radius:6px;padding:2px 5px}.box{max-width:700px;margin:0 auto;background:#fff;border:1px solid #e4e7ec;border-radius:14px;padding:28px 32px;box-shadow:0 8px 30px rgba(16,24,40,.08)}</style></head><body>';
        echo '<div class="box"><h1>PowerGarage cannot reach MariaDB</h1>';
        echo '<p>Start the database service and check the connection details in <code>config.php</code>.</p>';
        echo '<p><strong>Database:</strong> ' . htmlspecialchars(PG_DB_NAME, ENT_QUOTES, 'UTF-8') . '</p>';
        echo '<p><strong>Details:</strong> ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</p>';
        echo '<p>If the tables are missing, import <code>database/schema.sql</code>.</p></div></body></html>';
        exit;
    }

    return $pdo;
}
