<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Support;

use App\Domain\ValueObjects\Guid;
use InvalidArgumentException;

final class SqlQueryBuilder
{
    private const string TRANSACTION_ISOLATION = 'SET TRANSACTION ISOLATION LEVEL READ UNCOMMITTED;';

    public static function withIsolationLevel(string $sql): string
    {
        return self::TRANSACTION_ISOLATION . ' ' . $sql;
    }

    public static function escapeString(string $value): string
    {
        return "'" . \str_replace("'", "''", $value) . "'";
    }

    /**
     * @param list<string> $values
     *
     * @throws InvalidArgumentException
     */
    public static function buildInClause(array $values): string
    {
        if ($values === []) {
            throw new InvalidArgumentException('IN clause values cannot be empty');
        }

        $escaped = \array_map(self::escapeString(...), $values);

        return '(' . \implode(', ', $escaped) . ')';
    }

    /**
     * @param list<Guid> $guids
     *
     * @throws InvalidArgumentException
     */
    public static function buildGuidInClause(array $guids): string
    {
        $strings = \array_map(
            static fn(Guid $guid): string => $guid->value,
            $guids,
        );

        return self::buildInClause($strings);
    }
}
