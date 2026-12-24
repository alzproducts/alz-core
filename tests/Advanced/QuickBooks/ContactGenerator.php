<?php

declare(strict_types=1);

namespace Tests\Advanced\QuickBooks;

use Eris\Generator;
use Eris\Generator\GeneratedValue;
use Eris\Generator\GeneratedValueOptions;
use Eris\Generator\GeneratedValueSingle;
use Eris\Random\RandomRange;
use Webmozart\Assert\Assert;

/**
 * The eight texts of an order contact. Eris's own tuple shrinks every combination of its fields at once, which runs out of
 * memory on two contacts; this one empties or shortens one field at a time.
 *
 * @implements Generator<list<string>>
 */
final readonly class ContactGenerator implements Generator
{
    /**
     * @param non-empty-list<Generator<mixed>> $fields name, company, line 1, line 2, line 3, city, postcode, country
     */
    public function __construct(
        private array $fields,
    ) {}

    /**
     * @return GeneratedValueSingle<list<string>>
     */
    public function __invoke(mixed $size, RandomRange $rand): GeneratedValueSingle
    {
        $texts = [];
        foreach ($this->fields as $field) {
            $text = $field($size, $rand)->unbox();
            Assert::string($text);
            $texts[] = $text;
        }

        return GeneratedValueSingle::fromJustValue($texts);
    }

    /**
     * @param GeneratedValue<mixed> $element
     *
     * @return GeneratedValueOptions<list<string>>
     */
    public function shrink(GeneratedValue $element): GeneratedValueOptions
    {
        $texts = $element->unbox();
        Assert::isList($texts);
        Assert::allString($texts);

        $smaller = [];
        foreach ($texts as $index => $text) {
            $middle = \intdiv(\mb_strlen($text), 2);
            $candidates = ['', \mb_substr($text, 0, $middle), \mb_substr($text, $middle), \mb_substr($text, 0, -1)];
            foreach (\array_diff(\array_unique($candidates), [$text]) as $shorter) {
                $smaller[] = GeneratedValueSingle::fromJustValue(\array_values(\array_replace($texts, [$index => $shorter])));
            }
        }

        return new GeneratedValueOptions($smaller);
    }
}
