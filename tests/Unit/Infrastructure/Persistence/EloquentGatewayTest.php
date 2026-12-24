<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Persistence;

use App\Application\Contracts\DatabaseGatewayInterface;
use App\Domain\Exceptions\Api\DatabaseUnavailableException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Infrastructure\Linnworks\Models\SupplierModel;
use App\Infrastructure\Linnworks\Repositories\EloquentSupplierRepository;
use App\Infrastructure\Persistence\EloquentGateway;
use App\Infrastructure\Repositories\AbstractEloquentRepository;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(EloquentGateway::class)]
#[CoversClass(AbstractEloquentRepository::class)]
final class EloquentGatewayTest extends TestCase
{
    private DatabaseGatewayInterface&MockInterface $db;

    protected function setUp(): void
    {
        parent::setUp();

        $this->db = Mockery::mock(DatabaseGatewayInterface::class);
    }

    #[Test]
    public function a_row_rejected_as_a_duplicate_in_the_per_row_fallback_counts_as_failed(): void
    {
        $this->db->shouldReceive('transact')->once()->ordered()->andThrow(self::duplicate());
        $this->db->shouldReceive('transact')->once()->ordered()->andReturn(1);
        $this->db->shouldReceive('transact')->once()->ordered()->andThrow(self::duplicate());
        $this->db->shouldReceive('transact')->once()->ordered()->andReturn(1);

        $result = (new EloquentGateway($this->db))->batchUpsertMany(
            SupplierModel::class,
            [['external_id' => 'a'], ['external_id' => 'b'], ['external_id' => 'c']],
            ['external_id'],
        );

        self::assertSame(2, $result->succeeded);
        self::assertSame(1, $result->failed);
        self::assertSame(['b'], $result->failedReferences);
    }

    #[Test]
    public function an_outage_stops_a_batch_instead_of_counting_failed_rows(): void
    {
        $batchOutage = new DatabaseUnavailableException(retryAfter: 30);
        $rowOutage = new DatabaseUnavailableException(retryAfter: 5);
        $this->db->shouldReceive('transact')->times(3)->andThrowExceptions([$batchOutage, self::duplicate(), $rowOutage]);

        self::assertSame($batchOutage, $this->outageStoppingABatch());
        self::assertSame($rowOutage, $this->outageStoppingABatch());
    }

    #[Test]
    public function reconciling_against_an_empty_keep_list_deletes_nothing(): void
    {
        $this->db->shouldNotReceive('transact');

        $repository = new EloquentSupplierRepository($this->db, new EloquentGateway($this->db));

        self::assertSame(0, $repository->deleteWhereNotIn([]));
    }

    private function outageStoppingABatch(): DatabaseUnavailableException
    {
        try {
            (new EloquentGateway($this->db))->batchUpsertMany(SupplierModel::class, [['external_id' => 'a'], ['external_id' => 'b']], ['external_id']);
        } catch (DatabaseUnavailableException $e) {
            return $e;
        }

        self::fail('The outage was not thrown on');
    }

    private static function duplicate(): DuplicateRecordException
    {
        return new DuplicateRecordException('linnworks.suppliers', 'suppliers_supplier_name_unique');
    }
}
