<?php

declare(strict_types=1);

namespace App\Infrastructure\Support;

use Carbon\CarbonImmutable;

/**
 * @see https://datatracker.ietf.org/doc/html/rfc7231#section-7.1.3
 */
final class RetryAfterParser
{
    /**
     * @param int|string|null $headerValue Raw header value (string from HTTP, int from SDK metadata)
     * @param int|null $maxSeconds Maximum allowed seconds (prevents unreasonable waits)
     *
     * @return int|null Seconds to wait, or null if invalid/missing
     * @noinspection MultipleReturnStatementsInspection
     * @noinspection ParameterDefaultValueIsNotNullInspection
     */
    public static function parse(int|string|null $headerValue, ?int $maxSeconds = 300): ?int
    {
        if (($headerValue === null) || ($headerValue === '')) {
            return null;
        }

        $stringValue = (string) $headerValue;
        if (\is_numeric($stringValue)) {
            return self::capSeconds((int) $stringValue, $maxSeconds);
        }

        $now = CarbonImmutable::now()->getTimestamp();
        $timestamp = \strtotime($stringValue, $now);

        return $timestamp !== false ? self::capSeconds($timestamp - $now, $maxSeconds) : null;
    }

    /**
     * @return int|null Capped seconds, or null if non-positive
     */
    private static function capSeconds(int $seconds, ?int $maxSeconds): ?int
    {
        if ($seconds <= 0) {
            return null;
        }

        if (($maxSeconds !== null) && ($seconds > $maxSeconds)) {
            return $maxSeconds;
        }

        return $seconds;
    }
}
