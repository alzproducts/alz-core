<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Domain\Exceptions\Infrastructure\LockAcquisitionException;
use Closure;

interface LockManagerInterface
{
    /**
     * @param int $timeoutSeconds how long to wait for the lock before giving up
     * @param int $holdSeconds    how long the lock lives once acquired; it is never refreshed, so it must be at least
     *                            the callback's worst-case duration
     *
     * @template T
     *
     * @param-immediately-invoked-callable $callback
     * @param Closure(): T $callback
     *
     * @return T
     *
     * @throws LockAcquisitionException
     */
    public function withLock(string $name, int $timeoutSeconds, int $holdSeconds, Closure $callback): mixed;
}
