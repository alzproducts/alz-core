<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired;

use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Infrastructure\Shopwired\Enums\ShopwiredTraffic;
use App\Infrastructure\Support\RunningJob;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Redis\Factory as RedisFactory;
use Illuminate\Support\Sleep;
use Psr\Log\LoggerInterface;
use Throwable;
use UnexpectedValueException;

/**
 * Caps the requests every alz-core process sends to ShopWired, whose allowance is a 40-request bucket refilled at 2 a second.
 */
final readonly class ShopwiredRateLimiter
{
    public const string CONNECTION = 'shopwired-limiter';

    public const string KEY = 'shopwired-limiter';

    public const int WINDOW_SECONDS = 10;

    public const int REQUESTS_PER_WINDOW = 18;

    public const int BACKGROUND_REQUESTS_PER_WINDOW = 12;

    /** 2 seconds for the answer, and the 4 second pause before a fifth attempt, which nothing cuts short. */
    private const int SECONDS_A_REQUEST_NEEDS = 6;

    private const string SERVICE_NAME = 'Shopwired';

    private const int GRANTED = 0;

    /**
     * intentional: Redis::throttle keeps one count per window, and two throttles drift apart, so background jobs
     * could fill a whole window. One script counts both in the same window.
     *
     * Returns 0 when it grants a slot, otherwise the milliseconds until the window ends.
     */
    private const string TAKE_SLOT_SCRIPT = <<<'LUA'
        local limit, background_limit, window_ms = tonumber(ARGV[1]), tonumber(ARGV[2]), tonumber(ARGV[3])
        local is_background = ARGV[4] == 'background'
        local total = tonumber(redis.call('HGET', KEYS[1], 'total') or 0)
        local background = tonumber(redis.call('HGET', KEYS[1], 'background') or 0)

        if total >= limit or (is_background and background >= background_limit) then
            return math.max(1, redis.call('PTTL', KEYS[1]))
        end

        redis.call('HINCRBY', KEYS[1], 'total', 1)
        if is_background then
            redis.call('HINCRBY', KEYS[1], 'background', 1)
        end
        if total == 0 then
            redis.call('PEXPIRE', KEYS[1], window_ms)
        end

        return 0
        LUA;

    public function __construct(
        private RedisFactory $redis,
        private LoggerInterface $logger,
        private RunningJob $runningJob,
        private string $key = self::KEY,
    ) {}

    /**
     * @throws ExternalServiceUnavailableException when Redis fails, no slot frees within the wait, or the running job would end first
     */
    public function acquire(ShopwiredTraffic $traffic): void
    {
        $waitLeftMs = $traffic->maxWaitMs();
        $this->refuseWhenTheJobEndsTooSoon(waitMs: 0);

        while (($nextWindowMs = $this->tryAcquire($traffic)) !== null) {
            $this->refuseWhenTheJobEndsTooSoon($nextWindowMs);

            if ($nextWindowMs > $waitLeftMs) {
                throw new ExternalServiceUnavailableException(self::SERVICE_NAME, self::WINDOW_SECONDS, refusedByOwnLimiter: true);
            }

            Sleep::for($nextWindowMs)->milliseconds();
            $waitLeftMs -= $nextWindowMs;
        }
    }

    /**
     * @throws ExternalServiceUnavailableException
     */
    private function refuseWhenTheJobEndsTooSoon(int $waitMs): void
    {
        $secondsLeft = $this->runningJob->deadline()?->secondsLeft(CarbonImmutable::now());

        if ($secondsLeft !== null && $secondsLeft - (float) ($waitMs / 1000) < self::SECONDS_A_REQUEST_NEEDS) {
            // intentional: no retryAfter, as a release is never counted and an import that cannot finish in time would restart until its window ends.
            throw new ExternalServiceUnavailableException(self::SERVICE_NAME, refusedByOwnLimiter: true);
        }
    }

    /**
     * @return int|null null when it took a slot, otherwise the milliseconds until the next window
     *
     * @throws ExternalServiceUnavailableException when Redis fails
     */
    public function tryAcquire(ShopwiredTraffic $traffic): ?int
    {
        try {
            $answer = $this->redis->connection(self::CONNECTION)->command('eval', [
                self::TAKE_SLOT_SCRIPT,
                [$this->key, self::REQUESTS_PER_WINDOW, self::BACKGROUND_REQUESTS_PER_WINDOW, self::WINDOW_SECONDS * 1000, $traffic->value],
                1,
            ]);

            if (!\is_int($answer)) {
                throw new UnexpectedValueException('The limiter script did not answer a whole number.');
            }
        } catch (Throwable $e) {
            $this->logger->warning('ShopWired rate limiter unavailable', ['exception' => $e::class]);

            throw new ExternalServiceUnavailableException(self::SERVICE_NAME, null, $e, refusedByOwnLimiter: true);
        }

        return $answer === self::GRANTED ? null : $answer;
    }
}
