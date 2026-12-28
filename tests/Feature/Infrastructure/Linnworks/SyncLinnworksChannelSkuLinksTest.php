<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Linnworks;

use App\Application\Contracts\Linnworks\StockDashboardsClientInterface;
use App\Application\Linnworks\UseCases\SyncChannelSkuLinksUseCase;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Infrastructure\Linnworks\Clients\DashboardsClient;
use App\Infrastructure\Linnworks\Clients\StockDashboardsClient;
use App\Infrastructure\Linnworks\Contracts\LinnworksTransportInterface;
use App\Infrastructure\Linnworks\Queries\ChannelSkuLinksQuery;
use App\Infrastructure\Linnworks\Repositories\EloquentChannelSkuLinkRepository;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

#[CoversClass(SyncChannelSkuLinksUseCase::class)]
#[CoversClass(EloquentChannelSkuLinkRepository::class)]
#[CoversClass(ChannelSkuLinksQuery::class)]
final class SyncLinnworksChannelSkuLinksTest extends TestCase
{
    use DatabaseTransactions;

    private const string TABLE = 'linnworks.channel_sku_links';

    private LinnworksTransportInterface&MockInterface $transport;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->transport = Mockery::mock(LinnworksTransportInterface::class);
        $this->app->instance(
            StockDashboardsClientInterface::class,
            new StockDashboardsClient(new DashboardsClient($this->transport)),
        );
        DB::table(self::TABLE)->delete();
    }

    #[Test]
    public function it_stores_every_channels_skus_once_linked_or_not(): void
    {
        $rows = [self::row('CAL-1'), self::row('CAL-2'), ['Source' => 'EBAY', 'SubSource' => ''] + self::row('CAL-1'), ['StockItemId' => null] + self::row('CAL-3')];
        $this->respondWith($rows);
        $this->runSync();
        $this->respondWith($rows);

        $this->runSync();

        $this->assertSame(self::expected($rows), $this->stored());
    }

    #[Test]
    public function it_removes_a_dropped_link(): void
    {
        $kept = self::row('CAL-1');
        $this->respondWith([$kept, ['ChannelSKU' => 'CAL-2'] + $kept]);
        $this->runSync();
        $this->respondWith([$kept]);

        $this->runSync();

        $this->assertSame(self::expected([$kept]), $this->stored());
    }

    #[Test]
    public function an_upper_case_id_keeps_the_stored_row_instead_of_replacing_it(): void
    {
        $row = self::row('CAL-1');
        $this->respondWith([$row]);
        $this->runSync();
        $id = DB::table(self::TABLE)->value('id');
        $this->respondWith([['StockItemId' => \mb_strtoupper($row['StockItemId'])] + $row]);

        $this->runSync();

        $this->assertSame(self::expected([$row]), $this->stored());
        $this->assertSame($id, DB::table(self::TABLE)->value('id'));
    }

    #[Test]
    public function an_empty_response_changes_nothing_and_logs_a_warning(): void
    {
        $row = self::row('CAL-1');
        $this->respondWith([$row]);
        $this->runSync();
        $logger = Mockery::spy(LoggerInterface::class);
        $this->app->instance(LoggerInterface::class, $logger);
        $this->respondWith([]);

        $this->runSync();

        $this->assertSame(self::expected([$row]), $this->stored());
        $logger->shouldHaveReceived('warning')->once()
            ->with('Linnworks channel SKU link sync skipped: Linnworks returned no links');
    }

    #[Test]
    public function a_truncated_response_fails_the_sync_and_leaves_the_stored_rows(): void
    {
        $rows = [self::row('CAL-1'), self::row('CAL-2')];
        $this->respondWith($rows);
        $this->runSync();
        $this->respondWith([$rows[0]], totalResults: 2);

        try {
            $this->runSync();
            $this->fail('The sync accepted a truncated response');
        } catch (InvalidApiResponseException) {
            $this->assertSame(self::expected($rows), $this->stored());
        }
    }

    #[Test]
    #[DataProvider('malformedValues')]
    public function a_malformed_row_fails_the_sync_and_leaves_the_stored_rows(string $column, ?string $value): void
    {
        $row = self::row('CAL-1');
        $this->respondWith([$row]);
        $this->runSync();
        $this->respondWith([self::row('CAL-2'), [$column => $value] + $row]);

        try {
            $this->runSync();
            $this->fail('The sync accepted a malformed row');
        } catch (InvalidApiResponseException) {
            $this->assertSame(self::expected([$row]), $this->stored());
        }
    }

    /** @return iterable<string, array{string, string|null}> */
    public static function malformedValues(): iterable
    {
        yield 'null channel SKU' => ['ChannelSKU', null];
        yield 'non-guid stock item' => ['StockItemId', 'not-a-guid'];
    }

    private function runSync(): void
    {
        $this->app->make(SyncChannelSkuLinksUseCase::class)->execute();
    }

    /** @param list<array<string, string|null>> $rows */
    private function respondWith(array $rows, ?int $totalResults = null): void
    {
        $this->transport->expects('post')->andReturn(new Response(new Psr7Response(
            200,
            ['Content-Type' => 'application/json'],
            \json_encode(['IsError' => false, 'TotalResults' => $totalResults ?? \count($rows), 'Columns' => [], 'Results' => $rows], \JSON_THROW_ON_ERROR),
        )));
    }

    /** @return array{StockItemId: string, Source: string, SubSource: string, ChannelSKU: string} */
    private static function row(string $channelSku): array
    {
        return ['StockItemId' => (string) Str::uuid(), 'Source' => 'DATAIMPORTEXPORT', 'SubSource' => 'ShopWired', 'ChannelSKU' => $channelSku];
    }

    /**
     * @param list<array{StockItemId: string|null, Source: string, SubSource: string, ChannelSKU: string}> $rows
     *
     * @return list<string>
     */
    private static function expected(array $rows): array
    {
        $expected = \array_map(
            static fn(array $row): string => "{$row['StockItemId']}|{$row['Source']}|{$row['SubSource']}|{$row['ChannelSKU']}",
            $rows,
        );
        \sort($expected);

        return $expected;
    }

    /** @return list<string> */
    private function stored(): array
    {
        return DB::table(self::TABLE)
            ->get(['stock_item_id', 'source', 'sub_source', 'channel_sku'])
            ->map(static fn(object $r): string => "{$r->stock_item_id}|{$r->source}|{$r->sub_source}|{$r->channel_sku}")
            ->sort()
            ->values()
            ->all();
    }
}
