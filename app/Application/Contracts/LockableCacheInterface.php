<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use Closure;
use Exception;

interface LockableCacheInterface
{
    public function forget(string $key): void;

    /**
     * @template TValue
     *
     * @param-immediately-invoked-callable $factory
     * @param Closure(): TValue $factory
     * @param (Closure(mixed): bool)|null $validator
     *
     * @return TValue
     */
    public function remember(string $key, Closure $factory, int $ttl, ?Closure $validator = null): mixed;

    /**
     * @template TValue
     *
     * @param-immediately-invoked-callable $factory
     * @param Closure(): TValue $factory
     * @param (Closure(mixed): bool)|null $validator
     *
     * @return TValue
     *
     * @throws Exception
     */
    public function rememberOrStale(string $key, Closure $factory, int $ttl, ?Closure $validator = null): mixed;
}
