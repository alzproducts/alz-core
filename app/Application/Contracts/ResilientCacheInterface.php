<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use Closure;

interface ResilientCacheInterface
{
    /**
     * @template T
     * @param-immediately-invoked-callable $callback
     *
     * @param Closure(): T $callback
     *
     * @return T
     */
    public function remember(string $key, int $ttl, Closure $callback): mixed;

    /**
     * @param-immediately-invoked-callable $callback
     *
     * @param Closure(): ?int $callback
     */
    public function rememberInt(string $key, int $ttl, Closure $callback): ?int;

    public function get(string $key): mixed;

    public function put(string $key, mixed $value, int $ttl): void;

    public function forget(string $key): void;
}
