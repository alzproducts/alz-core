<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Catalog\Product\Enums;

use App\Domain\Catalog\Product\Enums\VariationInclude;
use App\Domain\Exceptions\Data\InvalidEnumValueException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(VariationInclude::class)]
final class VariationIncludeTest extends TestCase
{
    #[Test]
    public function values_lists_every_include_the_api_accepts(): void
    {
        self::assertSame(
            [
                'sale_settings',
                'inventory',
                'suppliers',
            ],
            VariationInclude::values(),
        );
    }

    #[Test]
    public function from_value_resolves_a_backing_value(): void
    {
        self::assertSame(VariationInclude::SaleSettings, VariationInclude::fromValue('sale_settings'));
    }

    #[Test]
    public function from_value_rejects_an_unknown_include(): void
    {
        $this->expectException(InvalidEnumValueException::class);

        VariationInclude::fromValue('saleSettings');
    }
}
