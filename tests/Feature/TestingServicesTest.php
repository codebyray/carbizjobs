<?php

use Illuminate\Cache\RedisStore;
use Illuminate\Redis\Connections\PhpRedisConnection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;

test('feature tests use isolated MySQL and Redis services', function () {
    expect(DB::getDriverName())->toBe('mysql')
        ->and(DB::selectOne('SELECT DATABASE() AS db')->db)->toMatch('/^carbizjobs_testing_db(?:_test_\d+)?$/')
        ->and(Redis::connection())->toBeInstanceOf(PhpRedisConnection::class)
        ->and(Redis::connection('cache'))->toBeInstanceOf(PhpRedisConnection::class)
        ->and(config('database.redis.default.database'))->toBe('12')
        ->and(config('database.redis.cache.database'))->toBe('13')
        ->and(config('queue.default'))->toBe('redis')
        ->and(config('session.driver'))->toBe('redis')
        ->and(Cache::getStore())->toBeInstanceOf(RedisStore::class);

    session()->put('probe', 'saved');
    session()->save();
    $sessionKey = session()->getHandler()->getCache()->getStore()->getPrefix().session()->getId();
    expect(Redis::connection()->exists($sessionKey))->toBeTruthy();

    // Exercise a real Redis push, reservation and completion without starting a worker.
    dispatch(static function () {
        Cache::put('queue-probe', 'handled', 60);
    })->onQueue('probe');

    expect(Queue::size('probe'))->toBe(1)->and(Cache::has('queue-probe'))->toBeFalse();
    Queue::pop('probe')->fire();
    expect(Queue::size('probe'))->toBe(0)
        ->and(Cache::get('queue-probe'))->toBe('handled')
        ->and(Redis::connection('cache')->exists(Cache::getPrefix().'queue-probe'))->toBeTruthy();
});
