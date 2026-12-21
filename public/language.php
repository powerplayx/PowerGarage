<?php
declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';

$language = normalize_language(query_str('lang'));
if ($language !== null) {
    set_language($language);
}

redirect(safe_language_next(query_str('next')));
