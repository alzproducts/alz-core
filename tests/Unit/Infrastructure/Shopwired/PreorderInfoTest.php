<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Shopwired;

use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Infrastructure\Shopwired\PreorderInfo;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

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
    }

    #[Test]
    #[DataProvider('comments')]
    public function it_reads_preorder_state_from_comments(?string $comments, bool $isPreorder, ?string $date): void
    {
        $info = PreorderInfo::fromComments($comments);

        self::assertSame($isPreorder, $info->isPreorder);
        self::assertSame($date, $info->date?->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function it_rejects_a_malformed_preorder_date(): void
    {
        $this->expectException(InvalidApiResponseException::class);

        PreorderInfo::fromComments('Preorder: 2026-01-15');
    }
}
