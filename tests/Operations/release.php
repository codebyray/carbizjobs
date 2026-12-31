<?php

use Illuminate\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

require dirname(__DIR__, 2).'/vendor/autoload.php';

umask(0077);
$root = dirname(__DIR__, 2);
$dir = sys_get_temp_dir().'/cbj-release-'.bin2hex(random_bytes(10));
$files = new Filesystem;
if (! mkdir($dir, 0700)) {
    throw new RuntimeException('Could not reserve an isolated release directory.');
}

try {
    // Copy application source and built assets only. No local env, database, uploads or bootstrap caches.
    foreach (['app', 'config', 'database/migrations', 'database/seeders', 'public/build', 'public/images', 'resources', 'routes'] as $path) {
        if (! is_dir("$root/$path") || ! $files->copyDirectory("$root/$path", "$dir/$path")) {
            throw new RuntimeException("Missing $path. Build the frontend before verifying the release.");
        }
    }
    foreach (['bootstrap/cache', 'storage/app/private', 'storage/app/public', 'storage/framework/cache/data',
        'storage/framework/sessions', 'storage/framework/views', 'storage/logs'] as $folder) {
        $files->ensureDirectoryExists("$dir/$folder");
    }
    foreach (['artisan', 'bootstrap/app.php', 'bootstrap/providers.php', 'public/index.php', 'composer.json', 'composer.lock'] as $path) {
        $files->copy("$root/$path", "$dir/$path");
    }
    touch("$dir/database/release.sqlite");

    // Strip inherited application settings, including CI database credentials and custom cache paths.
    $keep = ['PATH', 'HOME', 'TMPDIR', 'LANG', 'COMPOSER_HOME', 'COMPOSER_CACHE_DIR', 'COMPOSER_AUTH', 'COMPOSER_ALLOW_SUPERUSER'];
    $env = array_fill_keys(array_diff(array_keys(getenv()), $keep), false);
    $env = [
        'APP_ENV' => 'production', 'APP_DEBUG' => 'false', 'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
        'APP_URL' => 'https://board.example', 'PORTAL_DOMAIN' => 'board.example',
        'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => "$dir/database/release.sqlite",
        'QUEUE_CONNECTION' => 'redis', 'CACHE_STORE' => 'database', 'SESSION_DRIVER' => 'database',
        'SESSION_SECURE_COOKIE' => 'true', 'MAIL_MAILER' => 'array', 'LOG_CHANNEL' => 'single',
    ] + $env;

    $run = function (array $args, bool $expectFailure = false) use ($dir, $env): string {
        $process = new Process([PHP_BINARY, ...$args], $dir, $env, timeout: 240);
        $exit = $process->run();
        if ($exit !== ($expectFailure ? 1 : 0)) {
            fwrite(STDERR, substr($process->getErrorOutput(), -1500).substr($process->getOutput(), -1500));
            throw new RuntimeException('Release rehearsal failed at '.basename($args[0]).' '.($args[1] ?? ''));
        }

        return $process->getOutput();
    };

    $composer = getenv('COMPOSER_BINARY');
    if (! $composer || ! is_file($composer)) {
        throw new RuntimeException('Use composer verify:release.');
    }
    $run([$composer, 'install', '--no-dev', '--no-interaction', '--prefer-dist', '--optimize-autoloader', '--no-progress']);
    $run([$composer, 'check-platform-reqs', '--no-dev']);
    echo "PASS Installed locked production dependencies and checked platform requirements.\n";
    $run(['artisan', 'migrate', '--force', '--seed']);
    foreach (['storage:link', 'config:cache', 'route:cache', 'view:cache'] as $command) {
        $run(['artisan', $command]);
    }
    echo "PASS Migrated and seeded disposable SQLite, linked public storage and built production caches.\n";

    // Deliberately missing a real domain, mail transport and administrator. Never relax the production gate.
    $report = json_decode($run(['artisan', 'jobs:launch-check', '--json'], true), true, flags: JSON_THROW_ON_ERROR);
    foreach (['environment', 'assets', 'cache', 'storage', 'cookies', 'queues', 'persistence', 'payments', 'database', 'settings', 'taxonomy', 'support', 'demo', 'help', 'feeds'] as $id) {
        if (($report['checks'][$id]['status'] ?? null) !== 'passed') {
            throw new RuntimeException("Release preflight failed on $id.");
        }
    }
    foreach (['admin', 'mail', 'domains'] as $id) {
        if (($report['checks'][$id]['status'] ?? null) !== 'blocked') {
            throw new RuntimeException("Expected a rehearsal blocker for $id.");
        }
    }

    foreach (['board.example/up', 'board.example/', 'board.example/jobs', 'board.example/jobs/category/sales-management', 'board.example/pricing',
        'board.example/jobs/locations', 'board.example/help', 'board.example/privacy', 'board.example/sitemap.xml', 'board.example/robots.txt',
        'app.board.example/login', 'app.board.example/manifest.webmanifest', 'app.board.example/portal-worker.js',
        'app.board.example/shortcuts/applications',
        'admin.board.example/launch'] as $page) {
        $run([__DIR__.'/smoke.php', $page]);
    }
    echo "PASS Cached public pages, search discovery, login and protected admin routes on synthetic hosts.\n";
} finally {
    $files->deleteDirectory($dir);
}
