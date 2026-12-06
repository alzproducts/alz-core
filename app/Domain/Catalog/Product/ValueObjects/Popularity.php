<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\ValueObjects;

use Webmozart\Assert\Assert;

final readonly class Popularity
{
    public function __construct(
        public int $rank,
        public int $max,
    ) {
        Assert::greaterThanEq($rank, 1);
        Assert::lessThanEq($rank, $max);
        Assert::range($max, 2, 100);
    }

    public static function fromRank(?int $rank, ?int $max): ?self
    {
        return $rank === null || $max === null ? null : new self($rank, $max);
    }

    public function level(int $segments = 5): int
    {
        Assert::greaterThanEq($segments, 1);

        $strength = $this->max - $this->rank + 1;

        return (int) \ceil($strength / $this->max * $segments);
    }

    /**
     * @return array{rank: int, max: int, level: int}
     */
    public function toArray(): array
    {
        return [
            'rank' => $this->rank,
            'max' => $this->max,
            'level' => $this->level(),
        ];
    }
}
