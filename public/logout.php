<?php
declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(current_user() ? home_path_for_user(current_user()) : '/login.php');
}

verify_csrf();
auth_logout();
redirect('/login.php');
