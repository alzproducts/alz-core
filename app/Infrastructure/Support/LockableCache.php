<?php

declare(strict_types=1);

namespace App\Infrastructure\Support;

use App\Application\Contracts\LockableCacheInterface;
use Closure;
use Exception;
use Illuminate\Cache\CacheManager;
use Illuminate\Contracts\Cache\Lock;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class LockableCache implements LockableCacheInterface
{
    private const int LOCK_TIMEOUT_SECONDS = 30;
    private const int LOCK_WAIT_SECONDS = 10;

    public function __construct(
        private CacheManager $cache,
        private LoggerInterface $logger,
        private string $serviceName = 'cache',
    ) {}

    public function forget(string $key): void
    {
        try {
            $this->cache->forget($key);
        } catch (Throwable $e) {
            $this->logInfrastructureFailure('delete', $key, $e);
        }
    }

    /**
     * @template TValue
     * @param-immediately-invoked-callable $factory
     * @param Closure(): TValue $factory Must not return null (null signals infrastructure failure internally)
     *
     * @return TValue
     * @noinspection PhpDocSignatureInspection*/
    public function remember(string $key, Closure $factory, int $ttl, ?Closure $validator = null): mixed
    {
        $cached = $this->tryGet($key);
        if (self::isValid($cached, $validator)) {
            return $cached;
        }

        return $this->refreshValue($key, $factory, $ttl, $validator);
    }

    /**
     * @template TValue
     * @param-immediately-invoked-callable $factory
     * @param Closure(): TValue $factory Must not return null (null signals infrastructure failure internally)
     *
     * @return TValue
     * @throws Exception When factory fails and no stale value available
     * @noinspection PhpDocSignatureInspection*/
    public function rememberOrStale(string $key, Closure $factory, int $ttl, ?Closure $validator = null): mixed
    {
        $cached = $this->tryGet($key);
        if (self::isValid($cached, $validator)) {
            return $cached;
        }

        try {
            return $this->refreshValue($key, $factory, $ttl, $validator);
        } catch (Exception $e) {
            if ($cached !== null) {
                $this->logger->warning("{$this->serviceName} factory failed, returning stale value", [
                    'key' => $key,
                    'exception' => $e::class,
                    'message' => $e->getMessage(),
                ]);
                return $cached;
            }
            throw $e;
        }
    }

    private function tryGet(string $key): mixed
    {
        try {
            return $this->cache->get($key);
        } catch (Throwable $e) {
            $this->logInfrastructureFailure('read', $key, $e);

            return null;
        }
    }

    private function tryPut(string $key, mixed $value, int $ttl): void
    {
        try {
            $this->cache->put($key, $value, $ttl);
        } catch (Throwable $e) {
            $this->logInfrastructureFailure('write', $key, $e);
        }
    }

    private function refreshValue(
        string $key,
        Closure $factory,
        int $ttl,
        ?Closure $validator,
    ): mixed {
        $result = $this->tryRefreshWithLock($key, $factory, $ttl, $validator);
        if ($result !== null) {
            return $result;
        }

        $fresh = $factory();
        $this->tryPut($key, $fresh, $ttl);

        return $fresh;
    }

    private function tryRefreshWithLock(string $key, Closure $factory, int $ttl, ?Closure $validator): mixed
    {
        $lock = $this->acquireLock($key);
        if ($lock === null) {
            return null;
        }
        try {
            $cached = $this->tryGet($key);
            if (self::isValid($cached, $validator)) {
                return $cached;
            }
            $fresh = $factory();
            $this->tryPut($key, $fresh, $ttl);
            return $fresh;
        } finally {
            $lock->release();
        }
    }

    private function acquireLock(string $key): ?Lock
    {
        try {
            $lock = $this->cache->lock($key . ':lock', self::LOCK_TIMEOUT_SECONDS);

            if ($lock->block(self::LOCK_WAIT_SECONDS) !== true) {
                $this->logger->warning("{$this->serviceName} lock timeout", [
                    'key' => $key,
                    'wait_seconds' => self::LOCK_WAIT_SECONDS,
                ]);

                return null;
            }

            return $lock;
        } catch (Throwable $e) {
            $this->logInfrastructureFailure('lock', $key, $e);

            return null;
        }
    }

    private static function isValid(mixed $cached, ?Closure $validator): bool
    {
        if ($cached === null) {
            return false;
        }

        if ($validator === null) {
            return true;
        }

        return (bool) $validator($cached);
    }

    private function logInfrastructureFailure(string $operation, string $key, Throwable $e): void
    {
        $this->logger->warning("{$this->serviceName} {$operation} failed", [
            'operation' => $operation,
            'key' => $key,
            'exception' => $e::class,
            'message' => $e->getMessage(),
        ]);
    }
}
