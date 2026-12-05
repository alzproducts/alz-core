<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\CustomerService\ValueObjects;

use App\Domain\CustomerService\ValueObjects\Tag;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Tag::class)]
final class TagTest extends TestCase
{
    #[Test]
    public function from_name_trims_and_lowercases(): void
    {
        $tag = Tag::fromName('  Web-Form ');

        self::assertSame('web-form', $tag->name);
        self::assertNull($tag->id);
    }

    #[Test]
    public function with_id_trims_and_lowercases(): void
    {
        $tag = Tag::withId(' URGENT', 42);

        self::assertSame('urgent', $tag->name);
        self::assertSame(42, $tag->id);
    }

    #[Test]
    public function rejects_a_name_that_is_blank_once_trimmed(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Tag::fromName('   ');
    }
}
