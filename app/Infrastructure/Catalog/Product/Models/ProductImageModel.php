<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Product\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * @property string $id Internal UUID, kept when the image gets a new ShopWired ID
 * @property int $product_external_id ShopWired product ID
 * @property int|null $shopwired_image_id Current ShopWired image ID
 * @property string|null $shopwired_url Current ShopWired image URL
 * @property int|null $position ShopWired sort order
 * @property string|null $alt_text ShopWired's alt text
 * @property string|null $shop_copy_key Storage key of the copy made for the shop
 * @property int|null $shop_copy_width Pixels
 * @property int|null $shop_copy_height Pixels
 * @property int|null $shop_copy_file_size Bytes
 * @property int|null $shop_copy_settings_version Version of the output settings that made the shop copy
 * @property int|null $shop_copy_master_version Version of the master the shop copy was made from
 * @property CarbonImmutable|null $shop_copy_made_at When the shop copy was made
 * @property int|null $live_master_version Version of the master behind the shop copy that ShopWired shows
 * @property int|null $live_settings_version Version of the output settings behind the shop copy that ShopWired shows
 * @property string|null $upload_failure_reason Why the image is stuck: it could not be imported, no copy can be made from its current master, or ShopWired refused the copy
 * @property CarbonImmutable|null $import_failed_at When ShopWired's file could last not be imported, null once the image has a master
 * @property int|null $checked_shopwired_image_id ShopWired image ID at the last health check
 * @property int|null $checked_file_size Bytes of ShopWired's file at the last health check
 * @property CarbonImmutable|null $last_associated_at When the image was last known to be on its product
 * @property CarbonImmutable|null $removed_at When staff removed the image
 * @property string|null $removal_failure_reason Why the image is still on the product after staff tried to remove it
 * @property bool $awaits_sync Whether no product sync has listed the current ShopWired ID yet
 * @property CarbonImmutable|null $pending_cleanup_at When the image and its files may be deleted
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class ProductImageModel extends Model
{
    use HasUuids;

    protected $table = 'catalog.product_images';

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
            'shop_copy_made_at' => 'immutable_datetime',
            'import_failed_at' => 'immutable_datetime',
            'last_associated_at' => 'immutable_datetime',
            'removed_at' => 'immutable_datetime',
            'awaits_sync' => 'boolean',
            'pending_cleanup_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
