<?php

declare(strict_types=1);

namespace App\Infrastructure\Database\SqlObjects;

use App\Infrastructure\Database\Exceptions\SqlObjectException;
use Closure;

final readonly class DependencyOrder
{
    /**
     * @template T
     *
     * @param array<string, T> $items
     * @param Closure(T): list<string> $dependenciesOf the keys of the items it depends on
     *
     * @return array<string, T> the same items, each after the items it depends on
     *
     * @throws SqlObjectException
     */
    public static function dependenciesFirst(array $items, Closure $dependenciesOf): array
    {
        $ordered = [];

        while ($items !== []) {
            $waiting = \array_keys($items);
            $ready = \array_filter(
                $items,
                static fn(mixed $item): bool => \array_intersect($dependenciesOf($item), $waiting) === [],
            );

            if ($ready === []) {
                throw SqlObjectException::cycle($waiting);
            }

            $ordered = [...$ordered, ...$ready];
            $items = \array_diff_key($items, $ready);
        }

        return $ordered;
    }
}
