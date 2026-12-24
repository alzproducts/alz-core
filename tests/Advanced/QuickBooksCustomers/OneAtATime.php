<?php

declare(strict_types=1);

namespace Tests\Advanced\QuickBooksCustomers;

use Eris\Generator;
use Eris\Generator\GeneratedValue;
use Eris\Generator\GeneratedValueOptions;
use Eris\Generator\GeneratedValueSingle;
use Eris\Random\RandomRange;
use Webmozart\Assert\Assert;

/**
 * A list with one value from each part. Eris's own tuples and vectors shrink by every combination of shrunk parts, which
 * takes thousands of tries; this one simplifies one part at a time.
 *
 * @implements Generator<list<mixed>>
 */
final readonly class OneAtATime implements Generator
{
    /**
     * @var list<Generator<mixed>>
     */
    private array $parts;

    /**
     * @param Generator<mixed> ...$parts whose values need no other input to shrink
     */
    public function __construct(Generator ...$parts)
    {
        $this->parts = \array_values($parts);
    }

    /**
     * @param Generator<mixed> $part
     */
    public static function times(int $length, Generator $part): self
    {
        return new self(...\array_fill(0, $length, $part));
    }

    /**
     * @return GeneratedValueSingle<list<mixed>>
     */
    public function __invoke(mixed $size, RandomRange $rand): GeneratedValueSingle
    {
        return GeneratedValueSingle::fromJustValue(\array_map(
            static fn(Generator $part): mixed => $part($size, $rand)->unbox(),
            $this->parts,
        ));
    }

    /**
     * @param GeneratedValue<mixed> $element
     *
     * @return GeneratedValueOptions<list<mixed>>
     */
    public function shrink(GeneratedValue $element): GeneratedValueOptions
    {
        $values = $element->unbox();
        Assert::isList($values);

        $simpler = [];
        foreach ($this->parts as $index => $part) {
            foreach ($part->shrink(GeneratedValueSingle::fromJustValue($values[$index] ?? null)) as $option) {
                $changed = \array_values(\array_replace($values, [$index => $option->unbox()]));
                if ($changed !== $values) {
                    $simpler[] = GeneratedValueSingle::fromJustValue($changed);
                }
            }
        }

        // intentional: Eris throws on no options, so a list that cannot get simpler offers itself.
        return new GeneratedValueOptions($simpler === [] ? [GeneratedValueSingle::fromJustValue($values)] : $simpler);
    }
}
