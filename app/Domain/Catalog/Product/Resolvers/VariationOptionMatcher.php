<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\Resolvers;

use App\Domain\Catalog\Product\ValueObjects\ProductVariation;
use App\Domain\Catalog\Product\ValueObjects\ProductVariationOption;

final readonly class VariationOptionMatcher
{
    /**
     * @param list<ProductVariation> $candidates
     */
    public function findMatch(ProductVariation $target, array $candidates): ?ProductVariation
    {
        $targetKey = self::buildOptionKey($target);

        if ($targetKey === '') {
            return null;
        }

        foreach ($candidates as $candidate) {
            if (self::buildOptionKey($candidate) === $targetKey) {
                return $candidate;
            }
        }

        return null;
    }

    private static function buildOptionKey(ProductVariation $variation): string
    {
        if ($variation->options === []) {
            return '';
        }

        $pairs = \array_map(
            static fn(ProductVariationOption $opt): string => \mb_strtolower($opt->optionName) . ':' . \mb_strtolower($opt->valueName),
            $variation->options,
        );

        \sort($pairs);

        return \implode('|', $pairs);
    }
}
