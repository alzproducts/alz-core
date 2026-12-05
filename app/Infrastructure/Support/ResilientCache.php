<?php

declare(strict_types=1);

namespace App\Infrastructure\Support;

use App\Application\Contracts\ResilientCacheInterface;
use Closure;
use Illuminate\Cache\CacheManager;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class ResilientCache implements ResilientCacheInterface
{
    public function __construct(
        private CacheManager $cache,
        private LoggerInterface $logger,
    ) {}

    public function remember(string $key, int $ttl, Closure $callback): mixed
    {
        $cached = $this->tryGet($key);

        if ($cached !== null) {
            return $cached;
        }

        $value = $callback();
        $this->tryPut($key, $value, $ttl);

        return $value;
    }

    public function rememberInt(string $key, int $ttl, Closure $callback): ?int
    {
        $value = $this->remember($key, $ttl, $callback);

        return ($value === null) ? null : (int) $value;
    }

    public function get(string $key): mixed
    {
        return $this->tryGet($key);
    }

    public function put(string $key, mixed $value, int $ttl): void
    {
        $this->tryPut($key, $value, $ttl);
    }

    public function forget(string $key): void
    {
        try {
            $this->cache->store()->forget($key);
        } catch (Throwable $e) {
            $this->logFailure('delete', $key, $e);
        }
    }

    private function tryGet(string $key): mixed
    {
        try {
            return $this->cache->store()->get($key);
        } catch (Throwable $e) {
            $this->logFailure('read', $key, $e);

            return null;
        }
    }

    private function tryPut(string $key, mixed $value, int $ttl): void
    {
        try {
            $this->cache->store()->put($key, $value, $ttl);
        } catch (Throwable $e) {
            $this->logFailure('write', $key, $e);
        }
    }

    private function logFailure(string $operation, string $key, Throwable $e): void
    {
        $this->logger->warning("cache {$operation} failed", [
            'operation' => $operation,
            'key' => $key,
            'exception' => $e::class,
            'message' => $e->getMessage(),
        ]);
    }
}
