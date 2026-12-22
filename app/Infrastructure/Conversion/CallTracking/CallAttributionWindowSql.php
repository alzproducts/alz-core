<?php

declare(strict_types=1);

namespace App\Infrastructure\Conversion\CallTracking;

/**
 * `marketing.potential_conversions_view` repeats this predicate with its own window literal.
 */
final readonly class CallAttributionWindowSql
{
    /**
     * @param literal-string $visits
     *
     * @return literal-string
     */
    public static function visitLastShownAt(string $visits): string
    {
        return "COALESCE({$visits}.last_seen_at, {$visits}.created_at)";
    }

    /**
     * Binds one value: the window in hours.
     *
     * @param literal-string $calls
     * @param literal-string $visits
     *
     * @return literal-string
     */
    public static function callFallsInVisitWindow(string $calls, string $visits): string
    {
        $lastShownAt = self::visitLastShownAt($visits);

        return "{$calls}.created_at >= {$visits}.created_at"
            . " AND {$calls}.created_at < {$lastShownAt} + make_interval(hours => ?)";
    }
}
