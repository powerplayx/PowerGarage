<?php
declare(strict_types=1);

define('PG_NO_HTML_REWRITE', true);

require __DIR__ . '/../app/bootstrap.php';

$user = require_login();
$requestedGarageId = request_id('garage');
$ownGarageId = current_garage_id();

if (is_admin($user)) {
    $garageId = $requestedGarageId > 0 ? $requestedGarageId : $ownGarageId;
} else {
    $garageId = $requestedGarageId > 0 ? $requestedGarageId : $ownGarageId;
    if ($garageId <= 0 || $garageId !== $ownGarageId) {
        http_response_code(403);
        exit('You cannot access that garage logo.');
    }
}

$garage = $garageId > 0 ? garage_by_id($garageId) : null;
$file = $garage ? garage_logo_file($garageId) : null;
if (!$garage || $file === null) {
    http_response_code(404);
    exit('Logo not found.');
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = (string) $finfo->file($file);
$allowed = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp',
];
if (!isset($allowed[$mime])) {
    http_response_code(404);
    exit('Logo not found.');
}

session_write_close();
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($file));
header('Content-Disposition: inline; filename="garage-logo.' . $allowed[$mime] . '"');
header('Cache-Control: private, max-age=86400');
readfile($file);
exit;
