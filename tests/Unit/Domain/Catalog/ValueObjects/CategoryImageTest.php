<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Catalog\ValueObjects;

use App\Domain\Catalog\Category\ValueObjects\CategoryImage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CategoryImage::class)]
final class CategoryImageTest extends TestCase
{
    #[Test]
    public function it_constructs_and_holds_url_correctly(): void
    {
        $url = 'https://example.com/images/category.jpg';

        $categoryImage = new CategoryImage($url);

        self::assertSame($url, $categoryImage->url);
    }

    #[Test]
    public function it_accepts_an_empty_string_for_url(): void
    {
        $url = '';

        $categoryImage = new CategoryImage($url);

        self::assertSame($url, $categoryImage->url);
    }
}
