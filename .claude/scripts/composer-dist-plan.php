<?php

declare(strict_types=1);

/**
 * Prints a plan for seeding the Composer cache from git when the network proxy blocks GitHub zipballs.
 *
 * Usage: php composer-dist-plan.php <composer.lock> <cache-files-dir>
 * Output, one line per package missing from the cache: <cache file>\t<git URL>\t<commit SHA>\t<archive prefix>
 */

[, $lockFile, $cacheDir] = $argv + [null, 'composer.lock', ''];
$lock = json_decode((string) file_get_contents($lockFile), true);
if (! is_array($lock) || $cacheDir === '') {
    fwrite(STDERR, "usage: php composer-dist-plan.php <composer.lock> <cache-files-dir>\n");
    exit(2);
}

foreach (array_merge($lock['packages'] ?? [], $lock['packages-dev'] ?? []) as $package) {
    $dist = $package['dist'] ?? [];
    $url = (string) ($dist['url'] ?? '');
    if (($dist['type'] ?? '') !== 'zip' || ($dist['shasum'] ?? '') !== '') {
        continue;
    }
    if (preg_match('#^https://api\.github\.com/repos/([^/]+)/([^/]+)/zipball/([0-9a-f]{40})$#', $url, $m) !== 1) {
        continue;
    }
    $file = rtrim($cacheDir, '/') . '/' . $package['name'] . '/' . sha1($url) . '.zip';
    if (is_file($file) && filesize($file) > 0) {
        continue;
    }
    printf("%s\thttps://github.com/%s/%s.git\t%s\t%s-%s-%s/\n", $file, $m[1], $m[2], $m[3], $m[1], $m[2], substr($m[3], 0, 7));
}
