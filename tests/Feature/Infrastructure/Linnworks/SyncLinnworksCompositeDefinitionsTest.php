<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Linnworks;

use App\Application\Contracts\Linnworks\StockDashboardsClientInterface;
use App\Application\Linnworks\UseCases\SyncCompositeDefinitionsUseCase;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Infrastructure\Linnworks\Clients\DashboardsClient;
use App\Infrastructure\Linnworks\Clients\StockDashboardsClient;
use App\Infrastructure\Linnworks\Contracts\LinnworksTransportInterface;
use App\Infrastructure\Linnworks\Queries\CompositeDefinitionsQuery;
use App\Infrastructure\Linnworks\Repositories\EloquentCompositeDefinitionRepository;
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

#[CoversClass(SyncCompositeDefinitionsUseCase::class)]
#[CoversClass(EloquentCompositeDefinitionRepository::class)]
#[CoversClass(CompositeDefinitionsQuery::class)]
final class SyncLinnworksCompositeDefinitionsTest extends TestCase
{
    use DatabaseTransactions;

    private const string TABLE = 'linnworks.composite_definitions';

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
    public function it_stores_every_component_of_a_pack(): void
    {
        $pack = (string) Str::uuid();
        $rows = [self::row($pack, '1'), self::row($pack, '2'), self::row((string) Str::uuid(), '3')];
        $this->respondWith($rows);

        $this->runSync();

        $this->assertSame(self::expected($rows), $this->stored());
    }

    #[Test]
    public function it_updates_a_changed_quantity_and_removes_a_dropped_component(): void
    {
        $pack = (string) Str::uuid();
        $kept = self::row($pack, '1');
        $this->respondWith([$kept, self::row($pack, '1')]);
        $this->runSync();
        $changed = ['Quantity' => '4'] + $kept;
        $this->respondWith([$changed]);

        $this->runSync();

        $this->assertSame(self::expected([$changed]), $this->stored());
    }

    #[Test]
    public function upper_case_ids_update_the_stored_rows_instead_of_replacing_them(): void
    {
        $row = self::row((string) Str::uuid(), '2');
        $this->respondWith([$row]);
        $this->runSync();
        $id = DB::table(self::TABLE)->value('id');
        $this->respondWith([\array_map(\mb_strtoupper(...), $row)]);

        $this->runSync();

        $this->assertSame(self::expected([$row]), $this->stored());
        $this->assertSame($id, DB::table(self::TABLE)->value('id'));
    }

    #[Test]
    public function an_empty_response_changes_nothing_and_logs_a_warning(): void
    {
        $row = self::row((string) Str::uuid(), '2');
        $this->respondWith([$row]);
        $this->runSync();
        $logger = Mockery::spy(LoggerInterface::class);
        $this->app->instance(LoggerInterface::class, $logger);
        $this->respondWith([]);

        $this->runSync();

        $this->assertSame(self::expected([$row]), $this->stored());
        $logger->shouldHaveReceived('warning')->once()
            ->with('Linnworks composite definition sync skipped: Linnworks returned no definitions');
    }

    #[Test]
    public function a_truncated_response_fails_the_sync_and_leaves_the_stored_rows(): void
    {
        $pack = (string) Str::uuid();
        $rows = [self::row($pack, '1'), self::row($pack, '2')];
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
        $row = self::row((string) Str::uuid(), '2');
        $this->respondWith([$row]);
        $this->runSync();
        $this->respondWith([self::row((string) Str::uuid(), '1'), [$column => $value] + $row]);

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
        yield 'null component' => ['ComponentStockItemId', null];
        yield 'non-guid pack' => ['PackStockItemId', 'not-a-guid'];
        yield 'non-numeric quantity' => ['Quantity', 'two'];
    }

    private function runSync(): void
    {
        $this->app->make(SyncCompositeDefinitionsUseCase::class)->execute();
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

    /** @return array{PackStockItemId: string, ComponentStockItemId: string, Quantity: string} */
    private static function row(string $pack, string $quantity): array
    {
        return ['PackStockItemId' => $pack, 'ComponentStockItemId' => (string) Str::uuid(), 'Quantity' => $quantity];
    }

    /**
     * @param list<array{PackStockItemId: string, ComponentStockItemId: string, Quantity: string}> $rows
     *
     * @return list<string>
     */
    private static function expected(array $rows): array
    {
        $expected = \array_map(
            static fn(array $row): string => "{$row['PackStockItemId']} {$row['ComponentStockItemId']} {$row['Quantity']}.0000",
            $rows,
        );
        \sort($expected);

        return $expected;
    }

    /** @return list<string> */
    private function stored(): array
    {
        return DB::table(self::TABLE)
            ->get(['pack_stock_item_id', 'component_stock_item_id', 'quantity'])
            ->map(static fn(object $r): string => "{$r->pack_stock_item_id} {$r->component_stock_item_id} {$r->quantity}")
            ->sort()
            ->values()
            ->all();
    }
}
