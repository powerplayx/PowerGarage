#!/usr/bin/env php
<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Build/version utility
|--------------------------------------------------------------------------
| Usage:
|   php scripts/version.php              show current build and version
|   php scripts/version.php --bump       increment the build
|   php scripts/version.php --set=10     set a specific build
|
| version = 0.5 + build / 100
*/

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'CLI only';
    exit(1);
}

require __DIR__ . '/../app/version.php';

$root = dirname(__DIR__);
$buildFile = $root . '/BUILD';
$readmeFile = $root . '/README.md';
$options = getopt('', ['bump', 'set:', 'help']);

if (isset($options['help'])) {
    echo "Usage: php scripts/version.php [--bump | --set=N]\n";
    exit(0);
}
if (isset($options['bump']) && isset($options['set'])) {
    fwrite(STDERR, "Use either --bump or --set=N, not both.\n");
    exit(1);
}

$current = app_build_number();
$next = $current;

if (isset($options['bump'])) {
    $next = $current + 1;
} elseif (isset($options['set'])) {
    $value = trim((string) $options['set']);
    if (preg_match('/^\d+$/', $value) !== 1) {
        fwrite(STDERR, "Build must be a non-negative integer.\n");
        exit(1);
    }
    $next = (int) $value;
}

if ($next !== $current) {
    $readme = (string) file_get_contents($readmeFile);
    $marker = '/^- \*\*Version:\*\* .*$/m';
    $line = '- **Version:** v' . app_version_for_build($next) . ' (build ' . $next . ')';
    $updated = preg_replace($marker, $line, $readme, 1, $count);
    if ($updated === null || $count !== 1) {
        fwrite(STDERR, "Could not find the Version line in README.md.\n");
        exit(1);
    }
    if (file_put_contents($buildFile, $next . PHP_EOL) === false) {
        fwrite(STDERR, "Could not write BUILD.\n");
        exit(1);
    }
    if (file_put_contents($readmeFile, $updated) === false) {
        fwrite(STDERR, "Could not update README.md.\n");
        exit(1);
    }
}

echo 'Build ' . $next . ' (v' . app_version_for_build($next) . ")\n";
