<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Domain\Exceptions\Infrastructure\LockAcquisitionException;
use Closure;

interface LockManagerInterface
{
    /**
     * @template T
     *
     * @param-immediately-invoked-callable $callback
     * @param Closure(): T $callback
     *
     * @return T
     *
     * @throws LockAcquisitionException
     */
    public function withLock(string $name, int $timeoutSeconds, Closure $callback): mixed;
}
