<?php

/**
 * Vercel serverless entry point for SRMS (vercel-community/php runtime).
 *
 * Vercel's deployment filesystem is read-only; only /tmp is writable.
 * Laravel writes bootstrap caches and compiled Blade views to disk, so
 * relocate them to /tmp unless the environment already sets them.
 * Sessions live in the database, cache is per-request array (no cache
 * table exists), queues run synchronously, logs go to stderr, and
 * uploads go to the Neon S3 disk — nothing durable touches local disk.
 */

$tmpBase = '/tmp/srms';
foreach (['', '/views'] as $subdir) {
    if (!is_dir($tmpBase . $subdir)) {
        @mkdir($tmpBase . $subdir, 0777, true);
    }
}

$defaults = [
    'APP_CONFIG_CACHE'   => $tmpBase . '/config.php',
    'APP_ROUTES_CACHE'   => $tmpBase . '/routes.php',
    'APP_SERVICES_CACHE' => $tmpBase . '/services.php',
    'APP_PACKAGES_CACHE' => $tmpBase . '/packages.php',
    'APP_EVENTS_CACHE'   => $tmpBase . '/events.php',
    'VIEW_COMPILED_PATH' => $tmpBase . '/views',
    'LOG_CHANNEL'        => 'stderr',
    'SESSION_DRIVER'     => 'database',
    'CACHE_STORE'        => 'array',
    'QUEUE_CONNECTION'   => 'sync',
];

if (getenv('AWS_BUCKET')) {
    $defaults['FILESYSTEM_DISK'] = 's3';
}

foreach ($defaults as $key => $value) {
    if (!getenv($key)) {
        putenv("{$key}={$value}");
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
    }
}

chdir(dirname(__DIR__));

require __DIR__ . '/../public/index.php';
