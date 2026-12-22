<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Inventory;

use App\Application\Contracts\Operations\SkuChangeRepositoryInterface;
use App\Application\Inventory\Enums\SkuChangeStatus;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Inventory\Enums\SkuUpdateReason;
use App\Infrastructure\Operations\Repositories\EloquentSkuChangeRepository;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(EloquentSkuChangeRepository::class)]
final class SkuChangeStatusDatabaseContractTest extends TestCase
{
    use DatabaseTransactions;

    #[Test]
    public function database_rejects_a_completed_change_with_an_error(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('sku_changes_completed_check');

        DB::table('operations.sku_changes')->insert([
            'old_sku' => 'OLD',
            'new_sku' => 'NEW',
            'reason' => 'other',
            'status' => 'completed',
            'completed_at' => \now(),
            'error_message' => 'ShopWired failed',
        ]);
    }

    #[Test]
    public function status_check_constraint_allows_exactly_the_sku_change_statuses(): void
    {
        $definition = DB::selectOne(
            "SELECT pg_get_constraintdef(oid) AS definition FROM pg_constraint WHERE conrelid = 'operations.sku_changes'::regclass AND conname = 'sku_changes_status_check'",
        );
        self::assertNotNull($definition);

        \preg_match_all("/'(\\w+)'/", $definition->definition, $matches);

        $allowed = $matches[1];
        $statuses = \array_column(SkuChangeStatus::cases(), 'value');
        \sort($allowed);
        \sort($statuses);

        self::assertSame($statuses, $allowed);
    }

    #[Test]
    public function a_change_moves_only_from_the_status_the_caller_expects(): void
    {
        $repository = $this->app->make(SkuChangeRepositoryInterface::class);
        $id = $repository->create('OLD', Sku::fromTrusted('NEW'), SkuUpdateReason::Other);

        self::assertTrue($repository->transition($id, SkuChangeStatus::Started, SkuChangeStatus::LinnworksRenamed));
        self::assertFalse($repository->transition($id, SkuChangeStatus::Started, SkuChangeStatus::Failed, 'late'));
        self::assertTrue($repository->transition($id, SkuChangeStatus::LinnworksRenamed, SkuChangeStatus::Completed));

        $row = DB::table('operations.sku_changes')->where('id', $id)->first();
        self::assertNotNull($row);
        self::assertSame('completed', $row->status);
        self::assertNull($row->error_message);
        self::assertNotNull($row->completed_at);
    }
}
