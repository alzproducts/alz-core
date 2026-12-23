<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Product\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * @property string $id Internal UUID
 * @property int $product_external_id ShopWired product ID
 * @property int $shopwired_image_id ShopWired image that was replaced or removed
 * @property CarbonImmutable $created_at
 */
final class RetiredProductImageModel extends Model
{
    use HasUuids;

    public const null UPDATED_AT = null;

    protected $table = 'catalog.retired_product_images';

    protected $guarded = [];

    public $incrementing = false;

    protected $keyType = 'string';

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
        ];
    }
}
