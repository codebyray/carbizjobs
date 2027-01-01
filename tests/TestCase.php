<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Pagination\Paginator;
use Illuminate\Redis\Connections\PhpRedisConnection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;
use Laravel\Fortify\Features;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        // Set prefixes before the service providers resolve Redis and Horizon.
        $prefix = 'carbizjobs:test:'.bin2hex(random_bytes(10)).':';
        $_SERVER['REDIS_PREFIX'] = $prefix;
        $_SERVER['HORIZON_PREFIX'] = $prefix.'horizon:';

        $app = parent::createApplication();
        $connection = $app['db']->connection();
        $memory = $connection->getDriverName() === 'sqlite' && $connection->getDatabaseName() === ':memory:';
        $mysql = $connection->getDriverName() === 'mysql' && $connection->getDatabaseName() === 'carbizjobs_testing_db'
            && $connection->getConfig('host') === '127.0.0.1';

        // RefreshDatabase runs migrate:fresh before setUp returns.
        if (! $app->environment('testing') || ! ($memory || $mysql)) {
            throw new RuntimeException('Refusing to refresh a non-test database.');
        }

        if ($mysql) {
            if (config('database.redis.options.prefix') !== $prefix || config('horizon.prefix') !== $prefix.'horizon:') {
                throw new RuntimeException('Test Redis prefixes are missing.');
            }

            $this->beforeApplicationDestroyed(function () use ($app, $prefix) {
                // Rollbacks do not cover Redis. Only remove keys created by this test.
                foreach ($app['redis']->connections() ?? [] as $redis) {
                    foreach ($this->redisKeyBatches($redis, $prefix) as $keys) {
                        $redis->executeRaw(['UNLINK', ...$keys]);
                    }
                }
            });
        }

        return $app;
    }

    protected function setUp(): void
    {
        // A forbidden Livewire action can skip restoring the process-wide pagination views.
        Paginator::useTailwind();

        parent::setUp();

        // Fixture account IDs overlap local user IDs. Never clean up real uploads.
        Storage::fake('local');
        Storage::fake('public');
    }

    private function redisKeyBatches(PhpRedisConnection $redis, string $prefix): \Generator
    {
        // Use the wire-level cursor and full keys so the connection never adds a second prefix.
        $cursor = '0';
        do {
            [$cursor, $keys] = $redis->executeRaw(['SCAN', $cursor, 'MATCH', $prefix.'*', 'COUNT', 250]);
            if ($keys) {
                yield $keys;
            }
        } while ($cursor);
    }

    protected function travelWithRedisCache(int $seconds): void
    {
        // Redis uses wall time. Advance only expiring cache entries from this test.
        $store = Cache::getStore();
        $redis = $store->connection();
        $prefix = config('database.redis.options.prefix');
        foreach ($this->redisKeyBatches($redis, $prefix) as $keys) {
            foreach ($keys as $key) {
                $key = substr($key, strlen($prefix));
                $ttl = $redis->ttl($key);
                if ($ttl >= 0) {
                    $redis->expire($key, max(0, $ttl - $seconds));
                }
            }
        }

        $this->travel($seconds)->seconds();
    }

    protected function runScheduledCallbacks(): void
    {
        // Artisan subprocesses cannot see the current test's uncommitted fixtures.
        foreach (Schedule::events() as $event) {
            if ($event->command !== null) {
                $event->skip(fn () => true);
            }
        }

        $this->artisan('schedule:run')->assertSuccessful();
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
