<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Linnworks\Queries;

use App\Application\OrderRefund\DTOs\LinnworksRefundDTO;
use App\Application\OrderRefund\DTOs\LinnworksRefundLineDTO;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Infrastructure\Linnworks\Queries\BookedRefundsQuery;
use App\Infrastructure\Linnworks\Responses\SqlQueryResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(BookedRefundsQuery::class)]
final class BookedRefundsQueryTest extends TestCase
{
    private const string ORDER = '0f8fad5b-d9cb-469f-a165-70867728950e';

    private const string LINE = '7c9e6679-7425-40de-944b-e07fc1f90ae7';

    #[Test]
    public function the_lines_of_a_refund_are_gathered_under_it(): void
    {
        $refunds = self::map([
            self::row(['LineAmount' => '19.9500', 'IsShippingRefund' => 'False', 'fkOrderItemId' => self::LINE]),
            self::row(['LineAmount' => '6.0000', 'IsShippingRefund' => 'True']),
            self::row(['pkRefundHeaderId' => '12', 'Actioned' => 'True', 'HeaderAmount' => '1.0000']),
        ]);

        $this->assertSame([11, 12], \array_column($refunds, 'id'));
        $this->assertSame([false, true], \array_column($refunds, 'actioned'));
        $this->assertSame(2595, $refunds[0]->amount()?->pence);
        $this->assertSame(
            [[1995, false, self::LINE], [600, true, null]],
            \array_map(static fn(LinnworksRefundLineDTO $line): array => [$line->amount->pence, $line->isShipping, $line->orderItemId?->value], $refunds[0]->lines),
        );
        $this->assertSame([], $refunds[1]->lines);
    }

    #[Test]
    public function lines_that_do_not_add_up_to_the_refund_give_no_amount(): void
    {
        $refunds = self::map([self::row(['HeaderAmount' => '20.0000', 'LineAmount' => '19.9500', 'IsShippingRefund' => 'False'])]);

        $this->assertNull($refunds[0]->amount());
    }

    /**
     * @return iterable<string, array{array<string, string>, int}>
     */
    public static function unusableResponses(): iterable
    {
        yield 'truncated' => [[], 2];
        yield 'bad amount' => [['LineAmount' => 'abc'], 1];
        yield 'bad order ID' => [['fkOrderId' => 'x'], 1];
    }

    /**
     * @param array<string, string> $overrides
     */
    #[Test]
    #[DataProvider('unusableResponses')]
    public function an_unusable_response_is_refused(array $overrides, int $total): void
    {
        $this->expectException(InvalidApiResponseException::class);

        BookedRefundsQuery::withId(11)->mapResponse(new SqlQueryResponse(false, $total, [], [self::row($overrides)]));
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<LinnworksRefundDTO>
     */
    private static function map(array $rows): array
    {
        return BookedRefundsQuery::notYetMade()->mapResponse(new SqlQueryResponse(false, \count($rows), [], $rows));
    }

    /**
     * @param array<string, string> $overrides
     *
     * @return array<string, mixed>
     */
    private static function row(array $overrides): array
    {
        return [
            'pkRefundHeaderId' => '11',
            'fkOrderId' => self::ORDER,
            'CreatedDate' => '2026-12-21T09:00:00',
            'Actioned' => 'False',
            'HeaderAmount' => null,
            'LineAmount' => null,
            'IsShippingRefund' => null,
            'fkOrderItemId' => null,
            ...$overrides,
        ];
    }
}
