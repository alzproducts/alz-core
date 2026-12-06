<?php

declare(strict_types=1);

namespace Database\Seeders\ProductSlice\Builders;

use Database\Factories\ProductSlice\AbstractSliceRowFactory;
use Database\Seeders\ProductSlice\SeedProfile;

final readonly class PopularityBuilder
{
    public const string SNAPSHOT_DATE = '2026-10-01';

    public const int ALGORITHM_VERSION = 1;

    public const int MAX_RANK = 12;

    public function __construct(
        private SeedRandom $random,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function productSnapshots(SeedProfile $profile, Catalog $catalog): array
    {
        $products = \array_slice($catalog->productRows, 0, $profile->int('popularity.product_latest_rows'));
        $rows = [];

        foreach ($products as $product) {
            $rows[] = [
                'snapshot_date' => self::SNAPSHOT_DATE,
                'algorithm_version' => self::ALGORITHM_VERSION,
                'parent_external_id' => $product['external_id'] ?? null,
                'sku' => $product['sku'] ?? null,
                'title' => $product['title'] ?? null,
                'is_active' => $product['is_active'] ?? null,
                'calculated_sort_order' => $this->random->int(1, self::MAX_RANK),
                'current_sort_order' => $product['sort_order'] ?? null,
                ...$this->metrics(),
                ...self::timestamps(),
            ];
        }

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function skuSnapshots(SeedProfile $profile, Catalog $catalog): array
    {
        $skus = $this->random->sample($catalog->skus, $profile->int('popularity.sku_latest_rows'));
        $rows = [];

        foreach ($skus as $sku) {
            $rows[] = [
                'snapshot_date' => self::SNAPSHOT_DATE,
                'algorithm_version' => self::ALGORITHM_VERSION,
                'live_sku' => $sku->sku,
                'parent_external_id' => $sku->parentExternalId,
                'variation_external_id' => $sku->variationExternalId,
                'title' => $sku->title,
                'is_active' => $sku->isActive,
                'calculated_sort_order' => $this->random->int(1, self::MAX_RANK),
                'current_sort_order' => null,
                ...$this->metrics(),
                ...self::timestamps(),
            ];
        }

        return $rows;
    }

    /**
     * @return array<string, float>
     */
    private function metrics(): array
    {
        return [
            'main_qty' => (float) $this->random->int(0, 400),
            'main_turnover' => $this->random->money(0, 2_000_000),
            'recent_qty' => (float) $this->random->int(0, 60),
            'recent_turnover' => $this->random->money(0, 300_000),
            'main_qty_rank' => $this->ratio(),
            'main_turnover_rank' => $this->ratio(),
            'recent_qty_rank' => $this->ratio(),
            'recent_turnover_rank' => $this->ratio(),
            'main_score' => $this->ratio(),
            'recent_score' => $this->ratio(),
            'final_score' => $this->ratio(),
            'trend' => $this->random->int(-10_000, 10_000) / 10_000,
        ];
    }

    private function ratio(): float
    {
        return $this->random->int(0, 10_000) / 10_000;
    }

    /**
     * @return array{created_at: string, updated_at: string}
     */
    private static function timestamps(): array
    {
        return ['created_at' => AbstractSliceRowFactory::BASE_TIMESTAMP, 'updated_at' => AbstractSliceRowFactory::BASE_TIMESTAMP];
    }
}
