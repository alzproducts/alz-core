<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Shopwired;

use App\Infrastructure\Shopwired\PreorderInfo;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(PreorderInfo::class)]
final class PreorderInfoTest extends TestCase
{
    /**
     * @return iterable<string, array{?string, bool, ?string}>
     */
    public static function comments(): iterable
    {
        yield 'no comments' => [null, false, null];
        yield 'empty comments' => ['', false, null];
        yield 'unrelated comments' => ['Gift wrap please', false, null];
        yield 'undated marker' => ['Preorder item', true, null];
        yield 'dated marker' => ['Preorder: 15/01/2026', true, '2026-01-15 00:00:00'];
        yield 'dated marker mid-text' => ['Note PREORDER:  03/02/2026', true, '2026-02-03 00:00:00'];
        yield 'dated marker without date' => ['Preorder:', true, null];
        yield 'date followed by text' => ['preorder: 15/09/2018 back in stock late', true, '2018-09-15 00:00:00'];
        yield 'single-digit day and month' => ['preorder: 5/9/2018', true, '2018-09-05 00:00:00'];
    }

    #[Test]
    #[DataProvider('comments')]
    public function it_reads_preorder_state_from_comments(?string $comments, bool $isPreorder, ?string $date): void
    {
        Log::spy();

        $info = PreorderInfo::fromComments($comments, 9001, 77);

        self::assertSame($isPreorder, $info->isPreorder);
        self::assertSame($date, $info->date?->format('Y-m-d H:i:s'));
        Log::shouldNotHaveReceived('warning');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unreadableDates(): iterable
    {
        yield 'words' => ['preorder: soon'];
        yield 'ISO date' => ['preorder: 2026-01-15'];
        yield 'text before the date' => ['preorder: due 15/09/2018'];
        yield 'five-digit year' => ['preorder: 15/09/20188'];
    }

    #[Test]
    #[DataProvider('unreadableDates')]
    public function it_keeps_an_undated_preorder_and_warns_with_identifiers_only(string $comments): void
    {
        Log::spy();

        $info = PreorderInfo::fromComments($comments, 9001, 77);

        self::assertTrue($info->isPreorder);
        self::assertNull($info->date);
        Log::shouldHaveReceived('warning')->once()->with(
            'Unreadable preorder date on ShopWired order line, stored as an undated preorder',
            ['order_external_id' => 9001, 'product_id' => 77],
        );
    }
}
