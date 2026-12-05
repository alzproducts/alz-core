<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Queries\ProductList;

use App\Domain\Catalog\Product\Enums\ProductInclude;

final class ProductListFragmentFormat
{
    /**
     * @param list<ProductInclude> $includes
     */
    public static function shape(array $includes): string
    {
        $values = \array_values(\array_unique(\array_map(
            static fn(ProductInclude $include): string => $include->value,
            $includes,
        )));
        \sort($values);

        return $values === [] ? 'none' : \implode(',', $values);
    }

    public static function salt(string $release, string $shape): string
    {
        return $release . ':' . $shape;
    }
}
