<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Application version
|--------------------------------------------------------------------------
| The tracked BUILD file holds an integer build number. The display version
| follows the project rule: version = 0.5 + build / 100, formatted to two
| decimal places (build 1 => 0.51, build 100 => 1.50).
*/

function app_build_number(): int
{
    static $build = null;
    if ($build !== null) {
        return $build;
    }

    $file = dirname(__DIR__) . '/BUILD';
    $raw = is_file($file) ? trim((string) file_get_contents($file)) : '0';

    return $build = ctype_digit($raw) ? (int) $raw : 0;
}

function app_version_for_build(int $build): string
{
    $hundredths = 50 + max(0, $build);
    return intdiv($hundredths, 100) . '.' . str_pad((string) ($hundredths % 100), 2, '0', STR_PAD_LEFT);
}

function app_version(): string
{
    return app_version_for_build(app_build_number());
}
