<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\Resolvers;

final readonly class OneBasedIndexLookup
{
    /**
     * @template T
     *
     * @param list<T> $items
     *
     * @return T|null
     */
    public static function at(?int $oneBasedIndex, array $items): mixed
    {
        if ($oneBasedIndex === null || $oneBasedIndex < 1) {
            return null;
        }

        return $items[$oneBasedIndex - 1] ?? null;
    }
}
