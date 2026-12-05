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
    public function remember(string $key, int $ttl, Closure $callback, ?string $tag = null): mixed;

    /**
     * @param-immediately-invoked-callable $callback
     *
     * @param Closure(): ?int $callback
     */
    public function rememberInt(string $key, int $ttl, Closure $callback, ?string $tag = null): ?int;

    public function get(string $key, ?string $tag = null): mixed;

    public function put(string $key, mixed $value, int $ttl, ?string $tag = null): void;

    public function forget(string $key, ?string $tag = null): void;

    public function flushTag(string $tag): void;
}
