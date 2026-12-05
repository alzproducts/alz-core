<?php

declare(strict_types=1);

namespace App\Domain\Shared\Validation\Concerns;

use App\Domain\Shared\Validation\Contracts\ClearableColumnInterface;
use Webmozart\Assert\Assert;

trait AssertsMergePatchColumnsTrait
{
    /**
     * @param list<ClearableColumnInterface> $columns
     * @param array<string, scalar>          $valuesToSet
     * @param list<ClearableColumnInterface> $columnsToClear
     */
    private static function assertMergePatchColumns(array $columns, array $valuesToSet, array $columnsToClear): void
    {
        Assert::allOneOf(
            \array_keys($valuesToSet),
            self::columnNames($columns),
            'Unknown column in valuesToSet: %s.',
        );

        Assert::isEmpty(
            \array_intersect(\array_keys($valuesToSet), self::columnNames($columnsToClear)),
            'A column cannot appear in both valuesToSet and columnsToClear.',
        );

        Assert::allTrue(
            \array_map(static fn(ClearableColumnInterface $c): bool => $c->isClearable(), $columnsToClear),
            'Only clearable columns may appear in columnsToClear.',
        );
    }

    /**
     * @param list<ClearableColumnInterface> $columns
     *
     * @return list<int|string>
     */
    private static function columnNames(array $columns): array
    {
        return \array_map(static fn(ClearableColumnInterface $c): int|string => $c->value, $columns);
    }
}
