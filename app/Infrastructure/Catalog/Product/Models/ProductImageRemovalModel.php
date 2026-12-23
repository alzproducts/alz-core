<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Product\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * @property string $id Internal UUID
 * @property string $product_image_id
 * @property list<int>|null $shopwired_image_ids The ShopWired images to delete, null until the first delete call is due
 * @property array<int, int>|null $variation_image_ids Variation ID => the ShopWired image it showed before the first delete call
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read ProductImageModel $image
 */
final class ProductImageRemovalModel extends Model
{
    use HasUuids;

    protected $table = 'catalog.product_image_removals';

    protected $guarded = [];

    public $incrementing = false;

    protected $keyType = 'string';

    /**
     * @return BelongsTo<ProductImageModel, $this>
     */
    public function image(): BelongsTo
    {
        return $this->belongsTo(ProductImageModel::class, 'product_image_id');
    }

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'shopwired_image_ids' => 'array',
            'variation_image_ids' => 'array',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
