<?php
declare(strict_types=1);

define('PG_NO_HTML_REWRITE', true);

require __DIR__ . '/../app/bootstrap.php';

$user = require_login();
$id = request_id();

if (!is_admin($user) && !is_manager($user)) {
    deny_permission('Only garage managers and administrators can download subscription bills.');
}

$bill = fetch_one('SELECT * FROM garage_bills WHERE id = ?', [$id]);
if (!$bill) {
    http_response_code(404);
    exit('Bill not found.');
}

if (is_manager($user) && (int) $bill['garage_id'] !== (int) $user['garage_id']) {
    http_response_code(403);
    exit('You cannot access this bill.');
}

$baseDir = realpath(PG_STORAGE_DIR . '/bills');
$path = realpath(PG_STORAGE_DIR . '/' . $bill['file_path']);
if ($baseDir === false || $path === false || !str_starts_with($path, $baseDir . DIRECTORY_SEPARATOR) || !is_file($path)) {
    http_response_code(404);
    exit('The bill file is missing.');
}

$extension = pathinfo((string) $bill['original_name'], PATHINFO_EXTENSION);
$fallbackName = 'powergarage-bill-' . (int) $bill['id'] . ($extension !== '' ? '.' . preg_replace('/[^A-Za-z0-9]/', '', $extension) : '');
$originalName = str_replace(["\r", "\n", '"'], '', basename((string) $bill['original_name']));

header('Content-Type: ' . $bill['mime_type']);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: attachment; filename="' . $fallbackName . '"; filename*=UTF-8\'\'' . rawurlencode($originalName));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, max-age=0');

readfile($path);
exit;
