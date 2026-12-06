<?php

declare(strict_types=1);

namespace App\Infrastructure\AdSpend\Repositories;

use App\Application\AdSpend\DTOs\ProductDailySpendDTO;
use App\Application\Contracts\AdSpend\AdProductDailySpendRepositoryInterface;
use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\ValueObjects\DateRange;
use App\Infrastructure\AdSpend\Models\AdProductDailySpendModel;
use App\Infrastructure\Persistence\EloquentGateway;
use Carbon\CarbonImmutable;
use Override;

/**
 * EXCEPTION to AbstractEloquentRepository: rows are replaced per platform and date range, never saved one by one.
 */
final readonly class EloquentAdProductDailySpendRepository implements AdProductDailySpendRepositoryInterface
{
    private const int CHUNK_SIZE = 1000;

    private const array UPSERT_KEYS = ['platform', 'date', 'campaign_id', 'product_item_id'];

    public function __construct(
        private EloquentGateway $eloquentGateway,
    ) {}

    #[Override]
    public function replaceRange(AdPlatform $platform, DateRange $range, array $rows): void
    {
        $now = CarbonImmutable::now();
        $attributes = \array_map(
            static fn(ProductDailySpendDTO $row): array => ['platform' => $platform->value, ...AdProductDailySpendModel::attributesFrom($row, $now)],
            $rows,
        );

        $this->eloquentGateway->transact(function () use ($platform, $range, $attributes): void {
            $this->eloquentGateway->deleteWhereAllBetween(
                AdProductDailySpendModel::class,
                ['platform' => $platform->value],
                'date',
                $range->from->format('Y-m-d'),
                $range->to->format('Y-m-d'),
            );

            foreach (\array_chunk($attributes, self::CHUNK_SIZE) as $chunk) {
                $this->eloquentGateway->upsertMany(AdProductDailySpendModel::class, $chunk, self::UPSERT_KEYS);
            }
        });
    }
}
