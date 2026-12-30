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
 * @property int $master_version Version of the master the shop copy was made from
 * @property int $settings_version Version of the output settings that made the shop copy
 * @property int $width Pixels of the shop copy
 * @property int $height Pixels of the shop copy
 * @property list<int> $known_shopwired_image_ids Images the product had before the add call
 * @property CarbonImmutable $attempted_at When the last add call was sent
 * @property int|null $shopwired_image_id ShopWired's ID for the new image, null until it is saved on the image record
 * @property int|null $replaced_shopwired_image_id The image the new one takes the place of
 * @property array{images: list<array{id: int, url: string, description: string|null, sort_order: int}>, variation_image_ids: array<int, int>}|null $image_layout
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read ProductImageModel $image
 */
final class ProductImageUploadModel extends Model
{
    use HasUuids;

    protected $table = 'catalog.product_image_uploads';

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
            'known_shopwired_image_ids' => 'array',
            'image_layout' => 'array',
            'attempted_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
