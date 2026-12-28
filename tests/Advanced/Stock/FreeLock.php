<?php

declare(strict_types=1);

namespace Tests\Advanced\Stock;

use App\Application\Contracts\LockManagerInterface;
use Closure;

final class FreeLock implements LockManagerInterface
{
    public function withLock(string $name, int $timeoutSeconds, int $holdSeconds, Closure $callback): mixed
    {
        return $callback();
    }
}
