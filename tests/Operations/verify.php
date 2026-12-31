<?php

use App\Enums\NoticeTopic;
use App\Models\JobListing;
use App\Models\User;
use App\Services\NoticeCenter;
use App\Services\RuntimeHealth;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Tests\Operations\LocalSmtp;

require dirname(__DIR__, 2).'/vendor/autoload.php';

function verifyCondition(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
}

function awaitVerification(callable $ready, string $failure): void
{
    for ($i = 0; $i < 60; $i++) {
        if ($ready()) {
            return;
        }
        usleep(250000);
    }
    throw new RuntimeException($failure);
}

$root = dirname(__DIR__, 2);
chdir($root);
$local = Dotenv\Dotenv::createArrayBacked($root)->safeLoad();
verifyCondition(($local['APP_ENV'] ?? '') === 'local' && (getenv('APP_ENV') ?: 'local') === 'local',
    'Run this drill only in a local development checkout.');
umask(0077);
$id = bin2hex(random_bytes(8));
$source = "cbj_verify_$id";
$restore = "cbj_restore_$id";
$dir = sys_get_temp_dir()."/cbj-$id";
verifyCondition(mkdir($dir, 0700), 'Unable to reserve private temporary storage.');
$created = [];
$redis = $horizon = null;
$files = new Filesystem;
$stage = 'bootstrap';

try {
    foreach (['framework/views', 'framework/sessions', 'framework/cache/data', 'logs', 'app/private', 'app/public'] as $folder) {
        $files->ensureDirectoryExists("$dir/$folder");
    }
    $smtp = new LocalSmtp;
    $probe = stream_socket_server('tcp://127.0.0.1:0');
    $port = explode(':', stream_socket_get_name($probe, false))[1];
    fclose($probe);
    $redis = new Process(['redis-server', '--bind', '127.0.0.1', '--port', $port, '--save', '', '--appendonly', 'no', '--dir', $dir], timeout: null);
    $redis->start();
    awaitVerification(fn () => $redis->isRunning() && str_contains($redis->getOutput(), 'Ready to accept connections'), 'Test Redis did not start.');

    // Propagate isolation to the scheduler, Horizon supervisors and their child processes.
    $env = [
        'APP_ENV' => 'testing', 'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
        'APP_CONFIG_CACHE' => "$dir/config.php", 'APP_ROUTES_CACHE' => "$dir/routes.php",
        'LARAVEL_STORAGE_PATH' => $dir, 'APP_URL' => 'http://127.0.0.1', 'PORTAL_DOMAIN' => '(null)',
        'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => $source, 'DB_URL' => '', 'DB_SOCKET' => '', 'DB_HOST' => '127.0.0.1',
        'REDIS_URL' => '(null)', 'REDIS_HOST' => '127.0.0.1', 'REDIS_PORT' => $port, 'REDIS_CLIENT' => 'phpredis',
        'REDIS_PASSWORD' => '(null)', 'REDIS_USERNAME' => '(null)', 'REDIS_PREFIX' => "$id:", 'HORIZON_PREFIX' => "$id:horizon:",
        'QUEUE_CONNECTION' => 'redis', 'CACHE_STORE' => 'redis', 'SESSION_DRIVER' => 'redis',
        'REDIS_QUEUE' => 'default', 'REDIS_ALERTS_QUEUE' => 'alerts',
        'MAIL_MAILER' => 'smtp', 'MAIL_URL' => '(null)', 'MAIL_SCHEME' => 'smtp',
        'MAIL_HOST' => '127.0.0.1', 'MAIL_PORT' => (string) $smtp->port(), 'MAIL_FROM_ADDRESS' => 'sender@example.invalid',
        'MAIL_USERNAME' => '(null)', 'MAIL_PASSWORD' => '(null)', 'LOG_CHANNEL' => 'single',
        'STRIPE_SECRET' => '', 'STRIPE_ALLOW_LIVE' => 'false', 'THEJOBSAPI_KEY' => '', 'PARTNER_FEED_URL' => '',
        'THEJOBSAPI_SCHEDULED_SYNC' => 'false', 'BROADCAST_CONNECTION' => 'null',
    ];
    foreach ($env as $key => $value) {
        $_ENV[$key] = $_SERVER[$key] = $value;
        putenv("$key=$value");
    }

    $app = require $root.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    $db = config('database.connections.mysql');
    verifyCondition(app()->environment('testing') && $db['database'] === $source && ! $db['url']
        && $db['host'] === '127.0.0.1' && ! $db['unix_socket'] && storage_path() === $dir
        && config('database.default') === 'mysql' && config('queue.default') === 'redis'
        && config('mail.default') === 'smtp' && config('mail.mailers.smtp.host') === '127.0.0.1'
        && ! config('mail.mailers.smtp.url') && ! config('promotions.stripe_secret')
        && config('database.redis.default.port') === $port && config('mail.mailers.smtp.port') === (string) $smtp->port(),
        'Isolation checks failed. No fixtures created.');

    $stage = 'creating disposable databases';
    $admin = new PDO('mysql:host=127.0.0.1;port='.(int) $db['port'], $db['username'], $db['password']);
    foreach ([$source, $restore] as $name) {
        $admin->exec("CREATE DATABASE $name CHARACTER SET utf8mb4");
        $created[] = $name;
    }

    $stage = 'migrating and seeding';
    verifyCondition(Artisan::call('migrate', ['--force' => true]) === 0, 'Migration failed.');
    foreach ([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class] as $seeder) {
        verifyCondition(Artisan::call('db:seed', ['--class' => $seeder, '--force' => true]) === 0, 'Seeding failed.');
    }
    $user = User::factory()->create(['email' => 'candidate@example.invalid'])->assignRole('candidate');
    NoticeCenter::send($user, NoticeTopic::Security, 'Verification notice', 'Delivery check', 'dashboard');
    $alert = $user->jobAlerts()->make(['name' => 'Verification alert', 'frequency' => 'daily', 'filters' => ['q' => 'Technician']]);
    $alert->forceFill(['last_checked_at' => now()->subHour(), 'next_check_at' => now()->subMinute()])->save();
    $job = JobListing::factory()->remote()->published()->create(['title' => 'Verification Technician', 'published_at' => now()->subMinutes(2)]);

    $stage = 'scheduler';
    $artisan = fn (string $command) => new Process([PHP_BINARY, 'artisan', $command], $root, $env, timeout: 90);
    verifyCondition(! DB::table('job_sources')->where('is_enabled', true)->exists(), 'Feed imports must be disabled.');
    $artisan('schedule:run')->mustRun();
    $queue = app('queue')->connection();
    verifyCondition($queue->pendingSize('default') === 1 && $queue->pendingSize('alerts') === 1, 'Expected one queued notice and one job alert.');
    echo "PASS Scheduler queued a portal notice and job alert.\n";

    $stage = 'Horizon and SMTP';
    $horizon = $artisan('horizon');
    $horizon->start();
    $messages = [$smtp->receive(), $smtp->receive()];
    foreach (['Verification notice', 'Verification Technician'] as $needle) {
        verifyCondition(count(array_filter($messages, fn ($body) => str_contains($body, $needle))) === 1, "Missing or duplicate $needle.");
    }
    awaitVerification(fn () => $alert->fresh()->last_sent_at && DB::table('notifications')->where('mail_status', 'sent')->count() === 1
        && ! $queue->size('default') && ! $queue->size('alerts'), 'Delivery was not recorded or a queue did not drain.');
    $health = app(RuntimeHealth::class)->read();
    foreach (['scheduler', 'worker', 'alert_worker', 'horizon', 'queue', 'alert_queue', 'failed', 'mail'] as $key) {
        verifyCondition($health['checks'][$key]['state'] === 'Healthy', "$key did not report healthy.");
    }
    $horizon->stop(20, SIGTERM);
    echo "PASS Horizon delivered both messages to loopback SMTP. Worker and queue checks passed.\n";

    $stage = 'database and upload restore';
    $args = ['--no-defaults', '--host=127.0.0.1', '--port='.$db['port'], '--user='.$db['username']];
    $auth = ['MYSQL_PWD' => $db['password'] ?? ''];
    $dump = new Process(['mysqldump', ...$args, '--single-transaction', '--no-tablespaces', '--set-gtid-purged=OFF',
        '--skip-add-drop-table', '--result-file='.$dir.'/dump.sql', $source], env: $auth);
    $dump->mustRun();
    $import = new Process(['mysql', ...$args, $restore], env: $auth, input: fopen("$dir/dump.sql", 'rb'));
    $import->mustRun();
    config(['database.connections.restored' => ['database' => $restore] + $db]);
    $copy = DB::connection('restored');
    $tables = DB::connection()->getSchemaBuilder()->getTableListing($source, schemaQualified: false);
    $restoredTables = $copy->getSchemaBuilder()->getTableListing($restore, schemaQualified: false);
    verifyCondition($copy->selectOne('SELECT DATABASE() AS db')->db === $restore && $tables && $tables === $restoredTables,
        'Restored schema differs. Expected '.count($tables).' tables, got '.count($restoredTables).'.');
    foreach ($tables as $table) {
        verifyCondition(DB::table($table)->count() === $copy->table($table)->count(), "Row count differs for $table.");
    }
    verifyCondition($copy->table('job_listings')->where('id', $job->id)->value('title') === $job->title
        && $copy->table('users')->where('id', $user->id)->value('email') === $user->email
        && $copy->table('job_alerts')->where('id', $alert->id)->whereNotNull('last_sent_at')->exists(), 'Restored fixture mismatch.');

    $archive = new PharData("$dir/uploads.tar");
    foreach (['local', 'public'] as $disk) {
        $path = Storage::disk($disk)->path('verification.bin');
        verifyCondition(str_starts_with($path, $dir.'/app/'), 'Upload path is outside the drill.');
        Storage::disk($disk)->put('verification.bin', random_bytes(512));
        $archive->addFile($path, "$disk/verification.bin");
    }
    $archive->extractTo("$dir/restored");
    foreach (['local', 'public'] as $disk) {
        verifyCondition(hash_file('sha256', "$dir/restored/$disk/verification.bin")
            === hash_file('sha256', Storage::disk($disk)->path('verification.bin')), 'Restored upload differs.');
    }
    echo 'PASS Restored '.count($tables)." tables and verified both public and private files.\n";
} catch (Throwable $e) {
    // Keep subprocess output, DSNs, and environment variables out of the report.
    fwrite(STDERR, "FAIL $stage (".get_class($e).' at '.basename($e->getFile()).':'.$e->getLine().")\n");
    if (get_class($e) === RuntimeException::class) {
        fwrite(STDERR, $e->getMessage()."\n");
    }
    $failed = true;
} finally {
    $horizon?->stop(20, SIGTERM);
    $redis?->stop();
    foreach ($created as $name) {
        $admin->exec("DROP DATABASE $name");
    }
    $files->deleteDirectory($dir);
}
exit(isset($failed) ? 1 : 0);
