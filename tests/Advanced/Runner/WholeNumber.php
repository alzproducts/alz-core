<?php

declare(strict_types=1);

namespace Tests\Advanced\Runner;

use Eris\Generator;
use Eris\Generator\GeneratedValue;
use Eris\Generator\GeneratedValueOptions;
use Eris\Generator\GeneratedValueSingle;
use Eris\Random\RandomRange;
use Webmozart\Assert\Assert;

/**
 * Whole numbers in a range. Eris's own choose() shrinks by one at a time, which never ends on a wide range; this one also halves.
 *
 * @implements Generator<int>
 */
final readonly class WholeNumber implements Generator
{
    private function __construct(
        private int $lowest,
        private int $highest,
    ) {}

    public static function between(int $lowest, int $highest): self
    {
        Assert::lessThanEq($lowest, $highest);

        return new self($lowest, $highest);
    }

    /**
     * @return GeneratedValueSingle<int>
     */
    public function __invoke(mixed $size, RandomRange $rand): GeneratedValueSingle
    {
        return GeneratedValueSingle::fromJustValue($rand->rand($this->lowest, $this->highest));
    }

    /**
     * @param GeneratedValue<mixed> $element
     *
     * @return GeneratedValueOptions<int>
     */
    public function shrink(GeneratedValue $element): GeneratedValueOptions
    {
        $value = $element->unbox();
        Assert::integer($value);

        // intentional: Eris's oneOf() throws on no options, and skips an option equal to the value it is shrinking.
        $smaller = $value === $this->lowest
            ? [$value]
            : \array_unique([$this->lowest, $this->lowest + \intdiv($value - $this->lowest, 2), $value - 1]);

        return new GeneratedValueOptions(\array_map(
            static fn(int $option): GeneratedValueSingle => GeneratedValueSingle::fromJustValue($option),
            \array_values($smaller),
        ));
    }
}
