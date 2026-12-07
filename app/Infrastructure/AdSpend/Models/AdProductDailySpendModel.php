<?php

declare(strict_types=1);

namespace App\Infrastructure\AdSpend\Models;

use App\Application\AdSpend\DTOs\ProductDailySpendDTO;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $platform
 * @property string $date
 * @property int $campaign_id
 * @property string $product_item_id
 * @property string $cost
 * @property int $clicks
 * @property int $impressions
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class AdProductDailySpendModel extends Model
{
    protected $table = 'marketing.ad_product_daily_spend';

    protected $guarded = [];

    /**
     * @return array<string, mixed>
     */
    public static function attributesFrom(ProductDailySpendDTO $row, CarbonImmutable $now): array
    {
        return [
            'date' => $row->date,
            'campaign_id' => $row->campaignId,
            'product_item_id' => $row->productItemId,
            'cost' => $row->cost,
            'clicks' => $row->clicks,
            'impressions' => $row->impressions,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }
}
