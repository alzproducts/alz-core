<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Catalog\Category\Enums;

use App\Domain\Catalog\Category\Enums\CategoryInclude;
use App\Domain\Exceptions\Data\InvalidEnumValueException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CategoryInclude::class)]
final class CategoryIncludeTest extends TestCase
{
    #[Test]
    public function values_lists_every_include_the_api_accepts(): void
    {
        self::assertSame(
            [
                'description',
                'description2',
                'parent_ids',
                'custom_fields',
            ],
            CategoryInclude::values(),
        );
    }

    #[Test]
    public function from_value_resolves_a_backing_value(): void
    {
        self::assertSame(CategoryInclude::ParentIds, CategoryInclude::fromValue('parent_ids'));
    }

    #[Test]
    public function from_value_rejects_an_unknown_include(): void
    {
        $this->expectException(InvalidEnumValueException::class);

        CategoryInclude::fromValue('parentIds');
    }
}
