<?php

declare(strict_types=1);

namespace Tests\Support\Shopwired;

use App\Infrastructure\Shopwired\ShopwiredRateLimiter;
use App\Infrastructure\Support\RunningJob;
use Illuminate\Contracts\Redis\Factory;
use Illuminate\Redis\Connections\PhpRedisConnection;
use Override;
use Psr\Log\NullLogger;
use Redis;
use Throwable;

/**
 * Stands in for the limiter's Redis: each slot asked for gets the next scripted answer, and a slot once the script runs out.
 */
final class ScriptedLimiterRedis extends PhpRedisConnection implements Factory
{
    public int $asked = 0;

    /** @param list<int|Throwable> $answers 0 for a slot, otherwise the milliseconds until the next window, or the failure to throw */
    public function __construct(private array $answers = [])
    {
        parent::__construct(new Redis());
    }

    /** @param list<int|Throwable> $answers */
    public static function limiter(array $answers = []): ShopwiredRateLimiter
    {
        return new self($answers)->asLimiter();
    }

    public function asLimiter(RunningJob $runningJob = new RunningJob()): ShopwiredRateLimiter
    {
        return new ShopwiredRateLimiter($this, new NullLogger(), $runningJob);
    }

    #[Override]
    public function connection($name = null): self
    {
        return $this;
    }

    #[Override]
    public function command($method, array $parameters = []): int
    {
        ++$this->asked;
        $answer = \array_shift($this->answers) ?? 0;

        return $answer instanceof Throwable ? throw $answer : $answer;
    }
}
