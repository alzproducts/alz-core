<?php

declare(strict_types=1);

namespace Tests\Feature\Concerns;

use Illuminate\Support\Facades\DB;

trait SeedsShopwiredProductSkus
{
    /** @return int the product's external id */
    protected function product(string $sku, string $title): int
    {
        $externalId = $this->nextShopwiredExternalId++;

        DB::table('shopwired.products')->insert([
            'id' => \sprintf('%08x-0000-4000-8000-%012x', $externalId, 0),
            'external_id' => $externalId,
            'sku' => $sku,
            'title' => $title,
            'description' => '<p>Product</p>',
            'slug' => 'ppr-' . $externalId,
            'url' => '/ppr-' . $externalId,
            'price' => '10.00',
            'stock' => 5,
            'is_active' => true,
            'vat_exclusive' => false,
            'category_ids' => '[]',
            'images' => '[]',
            'custom_fields' => '{}',
            'filters' => '{}',
            'shopwired_created_at' => '2026-11-01 10:00:00+00',
            'shopwired_updated_at' => '2026-11-01 10:00:00+00',
            'created_at' => '2026-11-01 10:00:00+00',
            'updated_at' => '2026-11-01 10:00:00+00',
        ]);

        return $externalId;
    }

    protected function skuChange(string $oldSku, string $newSku): void
    {
        DB::table('operations.sku_changes')->insert([
            'old_sku' => $oldSku,
            'new_sku' => $newSku,
            'reason' => 'other',
            'created_at' => '2026-11-01 10:00:00+00',
            'completed_at' => '2026-11-01 10:00:00+00',
        ]);
    }
}
