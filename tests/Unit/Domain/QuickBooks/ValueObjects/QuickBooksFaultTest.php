<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\QuickBooks\ValueObjects;

use App\Domain\QuickBooks\Enums\QuickBooksFaultKind;
use App\Domain\QuickBooks\ValueObjects\QuickBooksFault;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(QuickBooksFault::class)]
final class QuickBooksFaultTest extends TestCase
{
    #[Test]
    public function it_keeps_the_kind_and_the_fault_details(): void
    {
        $fault = new QuickBooksFault(QuickBooksFaultKind::DuplicateDocNumber, '6140', 'DocNumber', 'Duplicate Document Number Error');

        self::assertSame(QuickBooksFaultKind::DuplicateDocNumber, $fault->kind);
        self::assertSame('6140', $fault->code);
        self::assertSame('DocNumber', $fault->element);
        self::assertSame('Duplicate Document Number Error', $fault->message);
    }

    #[Test]
    public function it_allows_every_detail_to_be_absent(): void
    {
        $fault = new QuickBooksFault(QuickBooksFaultKind::Validation);

        self::assertNull($fault->code);
        self::assertNull($fault->element);
        self::assertNull($fault->message);
    }

    /**
     * @return iterable<string, array{string|null, string|null, string|null}>
     */
    public static function emptyDetails(): iterable
    {
        yield 'empty code' => ['', 'DocNumber', 'Duplicate'];
        yield 'empty element' => ['6140', '', 'Duplicate'];
        yield 'empty message' => ['6140', 'DocNumber', ''];
    }

    #[Test]
    #[DataProvider('emptyDetails')]
    public function it_rejects_an_empty_detail(?string $code, ?string $element, ?string $message): void
    {
        $this->expectException(InvalidArgumentException::class);

        new QuickBooksFault(QuickBooksFaultKind::Validation, $code, $element, $message);
    }
}
