<?php

declare(strict_types=1);

namespace App\Infrastructure\Locking;

use App\Application\Contracts\LockManagerInterface;
use App\Domain\Exceptions\Infrastructure\LockAcquisitionException;
use Closure;
use Exception;
use Illuminate\Cache\CacheManager;
use Illuminate\Contracts\Cache\Lock;
use Psr\Log\LoggerInterface;

final readonly class CacheLockManager implements LockManagerInterface
{
    private const int HOLD_BUFFER_SECONDS = 10;

    public function __construct(
        private CacheManager $cache,
        private LoggerInterface $logger,
    ) {}

    /**
     * @template T
     * @param-immediately-invoked-callable $callback
     * @param Closure(): T $callback
     *
     * @return T
     *
     * @throws LockAcquisitionException
     */
    public function withLock(string $name, int $timeoutSeconds, Closure $callback): mixed
    {
        $lock = $this->acquire($name, $timeoutSeconds);

        try {
            return $callback();
        } finally {
            $this->release($lock, $name);
        }
    }

    /**
     * @throws LockAcquisitionException on a wait timeout or a lock-store failure
     */
    private function acquire(string $name, int $timeoutSeconds): Lock
    {
        try {
            $lock = $this->cache->lock("lock:{$name}", $timeoutSeconds + self::HOLD_BUFFER_SECONDS);
            $lock->block($timeoutSeconds);

            return $lock;
        } catch (Exception $e) {
            throw new LockAcquisitionException($name, $timeoutSeconds, $e);
        }
    }

    private function release(Lock $lock, string $name): void
    {
        try {
            $lock->release();
        } catch (Exception $e) {
            $this->logger->warning('Lock release failed', [
                'lock' => $name,
                'exception' => $e::class,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
