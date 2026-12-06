<?php

declare(strict_types=1);

namespace App\Infrastructure\Sentry;

use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Infrastructure\Exceptions\ApiRateLimitException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Random\RandomException;
use Sentry\Event;
use Sentry\EventHint;

final class SentryBeforeSendCallback
{
    /**
     * Required for config:cache serialization.
     *
     * @param array<string, mixed> $properties
     */
    public static function __set_state(array $properties): self
    {
        return new self();
    }

    /**
     * @var array<class-string>
     */
    private const array THROTTLED_EXCEPTIONS = [
        ExternalServiceUnavailableException::class,
        ApiRateLimitException::class,
        ThrottleRequestsException::class,
    ];

    public const int THROTTLED_SAMPLE_ONE_IN = 10;

    public function __invoke(Event $event, ?EventHint $hint): ?Event
    {
        $event = SentryEventScrubber::scrub($event);
        $exception = $hint?->exception;

        foreach (self::THROTTLED_EXCEPTIONS as $class) {
            if ($exception instanceof $class) {
                return self::keepsThrottledSample() ? $event : null;
            }
        }

        return $event;
    }

    private static function keepsThrottledSample(): bool
    {
        try {
            return \random_int(1, self::THROTTLED_SAMPLE_ONE_IN) === 1;
        } catch (RandomException) {
            return true;
        }
    }
}
