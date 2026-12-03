<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Linnworks;

use App\Application\Contracts\Linnworks\OrderDashboardsClientInterface;
use App\Application\Linnworks\UseCases\SyncOrderRelationsUseCase;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Infrastructure\Jobs\Linnworks\SyncLinnworksOrderRelationsJob;
use App\Infrastructure\Linnworks\Clients\DashboardsClient;
use App\Infrastructure\Linnworks\Clients\OrderDashboardsClient;
use App\Infrastructure\Linnworks\Contracts\LinnworksTransportInterface;
use App\Infrastructure\Linnworks\Queries\OrderRelationsQuery;
use App\Infrastructure\Linnworks\Repositories\EloquentOrderRelationRepository;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Tests\TestCase;
use Throwable;

#[CoversClass(SyncOrderRelationsUseCase::class)]
#[CoversClass(EloquentOrderRelationRepository::class)]
#[CoversClass(OrderRelationsQuery::class)]
final class SyncLinnworksOrderRelationsTest extends TestCase
{
    use DatabaseTransactions;

    private const string TABLE = 'linnworks.order_relations';

    private LinnworksTransportInterface&MockInterface $transport;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->transport = Mockery::mock(LinnworksTransportInterface::class);
        $this->app->instance(
            OrderDashboardsClientInterface::class,
            new OrderDashboardsClient(new DashboardsClient($this->transport)),
        );
        DB::table(self::TABLE)->delete();
    }

    #[Test]
    public function it_stores_one_relation_of_each_link_type(): void
    {
        $rows = [
            self::row(linkType: 'ORDER MERGE'),
            self::row(linkType: 'SPLIT'),
            self::row(linkType: 'Order item resend'),
            self::row(linkType: 'Order item exchange'),
        ];
        $this->respondWith($rows);

        $this->runSync();

        $this->assertSame(self::expected($rows), $this->storedRelations());
    }

    #[Test]
    public function it_removes_a_stored_relation_the_response_no_longer_holds(): void
    {
        $kept = self::row(linkType: 'SPLIT');
        $this->storeAll([self::row(linkType: 'ORDER MERGE'), $kept]);
        $this->respondWith([$kept]);

        $this->runSync();

        $this->assertSame(self::expected([$kept]), $this->storedRelations());
    }

    #[Test]
    public function a_query_error_leaves_the_stored_relations_unchanged(): void
    {
        $stored = [self::row(linkType: 'SPLIT'), self::row(linkType: 'ORDER MERGE')];
        $this->storeAll($stored);
        $this->transport->allows('post')->andReturn(self::response([
            'IsError' => true, 'TotalResults' => 0, 'Columns' => [], 'Results' => [],
        ]));

        $this->assertSyncFails(InvalidApiResponseException::class);

        $this->assertSame(self::expected($stored), $this->storedRelations());
    }

    #[Test]
    public function running_twice_on_the_same_response_leaves_the_same_rows_as_once(): void
    {
        $rows = [self::row(linkType: 'SPLIT'), self::row(linkType: 'Order item resend')];
        $this->respondWith($rows);

        $this->runSync();
        $once = $this->storedRelations();
        $this->runSync();

        $this->assertSame(self::expected($rows), $once);
        $this->assertSame($once, $this->storedRelations());
        $this->assertSame(2, DB::table(self::TABLE)->count());
    }

    #[Test]
    public function it_stores_a_relation_whose_parent_order_is_not_stored(): void
    {
        $row = self::row(linkType: 'ORDER MERGE');
        $this->assertFalse(DB::table('linnworks.orders')->where('linnworks_order_id', $row['ParentOrderId'])->exists());
        $this->respondWith([$row]);

        $this->runSync();

        $this->assertSame(self::expected([$row]), $this->storedRelations());
    }

    #[Test]
    public function it_overwrites_a_stored_relation_with_the_responses_values(): void
    {
        $stored = self::row(linkType: 'SPLIT');
        $this->storeAll([$stored]);
        $changed = self::row(linkType: 'Order item exchange', relationId: $stored['pkRowId']);
        $this->respondWith([$changed]);

        $this->runSync();

        $this->assertSame(self::expected([$changed]), $this->storedRelations());
    }

    #[Test]
    public function an_empty_successful_response_changes_nothing_and_logs_a_warning(): void
    {
        $stored = [self::row(linkType: 'SPLIT')];
        $this->storeAll($stored);
        $this->respondWith([]);
        $logger = Mockery::spy(LoggerInterface::class);
        $this->app->instance(LoggerInterface::class, $logger);

        $this->runSync();

        $this->assertSame(self::expected($stored), $this->storedRelations());
        $logger->shouldHaveReceived('warning')->once()->with('Linnworks order relation sync skipped: Linnworks returned no relations');
    }

    #[Test]
    public function a_failed_stale_delete_leaves_the_stored_relations_unchanged(): void
    {
        $changedOne = self::row(linkType: 'SPLIT');
        $droppedOne = self::row(linkType: 'ORDER MERGE');
        $stored = [$changedOne, $droppedOne];
        $this->storeAll($stored);
        $this->respondWith([self::row(linkType: 'Order item resend', relationId: $changedOne['pkRowId'])]);
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION pg_temp.refuse_relation_delete() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN RAISE EXCEPTION 'forced delete failure'; END $$;
            CREATE TRIGGER refuse_relation_delete BEFORE DELETE ON linnworks.order_relations
            FOR EACH ROW EXECUTE FUNCTION pg_temp.refuse_relation_delete();
            SQL);

        $this->assertSyncFails(DatabaseOperationFailedException::class);

        $this->assertSame(self::expected($stored), $this->storedRelations());
    }

    #[Test]
    public function a_row_with_a_null_child_id_leaves_the_stored_relations_unchanged(): void
    {
        $stored = [self::row(linkType: 'SPLIT')];
        $this->storeAll($stored);
        $this->respondWith([self::row(linkType: 'ORDER MERGE'), ['ChildOrderId' => null] + self::row(linkType: 'SPLIT')]);

        $this->assertSyncFails(InvalidApiResponseException::class);

        $this->assertSame(self::expected($stored), $this->storedRelations());
    }

    private function runSync(): void
    {
        $this->app->call([new SyncLinnworksOrderRelationsJob(), 'handle']);
    }

    /**
     * @param class-string<Throwable> $expected
     */
    private function assertSyncFails(string $expected): void
    {
        try {
            $this->runSync();
        } catch (Throwable $e) {
            $this->assertInstanceOf($expected, $e);

            return;
        }

        $this->fail("The sync did not fail with {$expected}");
    }

    /**
     * @param list<array<string, string|null>> $rows
     */
    private function respondWith(array $rows): void
    {
        $this->transport->allows('post')->andReturn(self::response([
            'IsError' => false, 'TotalResults' => \count($rows), 'Columns' => [], 'Results' => $rows,
        ]));
    }

    /**
     * @param array<string, mixed> $body
     */
    private static function response(array $body): Response
    {
        return new Response(new Psr7Response(200, ['Content-Type' => 'application/json'], \json_encode($body, \JSON_THROW_ON_ERROR)));
    }

    /**
     * @return array{pkRowId: string, ParentOrderId: string, ChildOrderId: string, LinkType: string}
     */
    private static function row(string $linkType, ?string $relationId = null): array
    {
        return [
            'pkRowId' => $relationId ?? (string) Str::uuid(),
            'ParentOrderId' => (string) Str::uuid(),
            'ChildOrderId' => (string) Str::uuid(),
            'LinkType' => $linkType,
        ];
    }

    /**
     * @param list<array{pkRowId: string, ParentOrderId: string, ChildOrderId: string, LinkType: string}> $rows
     */
    private function storeAll(array $rows): void
    {
        DB::table(self::TABLE)->insert(\array_map(static fn(array $row): array => [
            'id' => (string) Str::uuid(),
            'linnworks_relation_id' => $row['pkRowId'],
            'parent_linnworks_order_id' => $row['ParentOrderId'],
            'child_linnworks_order_id' => $row['ChildOrderId'],
            'link_type' => $row['LinkType'],
            'created_at' => \now(),
            'updated_at' => \now(),
        ], $rows));
    }

    /**
     * @param list<array{pkRowId: string, ParentOrderId: string, ChildOrderId: string, LinkType: string}> $rows
     *
     * @return list<string>
     */
    private static function expected(array $rows): array
    {
        $relations = \array_map(
            static fn(array $row): string => "{$row['pkRowId']} {$row['ParentOrderId']} {$row['ChildOrderId']} {$row['LinkType']}",
            $rows,
        );
        \sort($relations);

        return $relations;
    }

    /**
     * @return list<string>
     */
    private function storedRelations(): array
    {
        return DB::table(self::TABLE)
            ->orderBy('linnworks_relation_id')
            ->get(['linnworks_relation_id', 'parent_linnworks_order_id', 'child_linnworks_order_id', 'link_type'])
            ->map(static fn(object $r): string => "{$r->linnworks_relation_id} {$r->parent_linnworks_order_id} {$r->child_linnworks_order_id} {$r->link_type}")
            ->sort()
            ->values()
            ->all();
    }
}
