<?php
declare(strict_types=1);

require __DIR__ . '/../../app/bootstrap.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/admin/');
}

verify_csrf();

$garageId = request_id('id');
$garage = $garageId > 0 ? garage_by_id($garageId) : null;
if (!$garage) {
    flash('error', 'That garage could not be found.');
    redirect('/admin/');
}

$_SESSION['admin_garage_id'] = (int) $garage['id'];
flash('success', 'Opened the ' . data_marker($garage['name']) . ' workspace.');
redirect('/');
