<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Models;

use App\Domain\Catalog\Order\ValueObjects\Order;
use App\Infrastructure\Contracts\EloquentDomainMappableInterface;
use App\Infrastructure\Shopwired\Mappers\OrderModelMapper;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;

/**
 * @property string $id
 * @property int $external_id
 * @property int $reference
 * @property float $total
 * @property float $sub_total_net
 * @property float $shipping_total_net
 * @property float $original_shipping_total_net
 * @property float|null $tax_value
 * @property bool $line_item_vat_calculation
 * @property int $status_id
 * @property int|null $status_sort_order
 * @property string $status_name
 * @property string $status_type
 * @property string $lifecycle_status
 * @property string $pre_order_status
 * @property int $customer_id
 * @property int $customer_type
 * @property string|null $customer_date_of_birth
 * @property array<string, mixed>|null $customer_device_info
 * @property string $billing_name
 * @property string $billing_email
 * @property string|null $billing_telephone
 * @property string|null $billing_company
 * @property string $billing_address_line1
 * @property string|null $billing_address_line2
 * @property string|null $billing_address_line3
 * @property string $billing_city
 * @property string|null $billing_province
 * @property string|null $billing_state
 * @property string $billing_postcode
 * @property string $billing_country
 * @property int $billing_country_id
 * @property string $delivery_name
 * @property string $delivery_email
 * @property string|null $delivery_telephone
 * @property string|null $delivery_company
 * @property string $delivery_address_line1
 * @property string|null $delivery_address_line2
 * @property string|null $delivery_address_line3
 * @property string $delivery_city
 * @property string|null $delivery_province
 * @property string|null $delivery_state
 * @property string $delivery_postcode
 * @property string $delivery_country
 * @property int $delivery_country_id
 * @property int|null $shipping_id
 * @property string|null $shipping_method
 * @property float $shipping_charge_net
 * @property float|null $shipping_vat_rate
 * @property string|null $tracking_url
 * @property string|null $invoice_url
 * @property string $payment_method
 * @property string|null $payment_method_raw
 * @property string|null $transaction_id
 * @property bool $marketing
 * @property bool $has_vat_relief
 * @property bool $is_archived
 * @property bool $is_anonymized
 * @property string|null $comments
 * @property string|null $customer_reference_number
 * @property array<string, mixed>|null $custom_fields
 * @property CarbonImmutable $order_placed_at
 * @property CarbonImmutable|null $delivery_date
 * @property string|null $customer_key
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 *
 * @implements EloquentDomainMappableInterface<Order>
 */
final class OrderModel extends Model implements EloquentDomainMappableInterface
{
    use HasUuids;

    protected $table = 'shopwired.orders';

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
            'total' => 'float',
            'sub_total_net' => 'float',
            'shipping_total_net' => 'float',
            'original_shipping_total_net' => 'float',
            'tax_value' => 'float',
            'shipping_charge_net' => 'float',
            'shipping_vat_rate' => 'float',
            'customer_device_info' => 'array',
            'custom_fields' => 'array',
            'line_item_vat_calculation' => 'boolean',
            'is_archived' => 'boolean',
            'is_anonymized' => 'boolean',
            'order_placed_at' => 'immutable_datetime',
            'delivery_date' => 'immutable_date',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<OrderProductModel, $this>
     */
    public function products(): HasMany
    {
        $resolved = new OrderProductModel()->setTable(OrderProductModel::RESOLVED_VIEW);

        return $this->newHasMany($resolved->newQuery(), $this, $resolved->qualifyColumn('order_id'), 'id');
    }

    /**
     * @return HasMany<OrderDiscountModel, $this>
     */
    public function discounts(): HasMany
    {
        return $this->hasMany(OrderDiscountModel::class, 'order_id', 'id');
    }

    /**
     * @return HasMany<OrderRefundModel, $this>
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(OrderRefundModel::class, 'order_id', 'id');
    }

    /**
     * @return HasMany<OrderAdminCommentModel, $this>
     */
    public function adminComments(): HasMany
    {
        return $this->hasMany(OrderAdminCommentModel::class, 'order_id', 'id');
    }

    public function toDomain(): Order
    {
        return OrderModelMapper::fromModelWithRelations($this);
    }

    /**
     * @param Order $entity
     *
     * @return array<string, mixed>
     */
    public static function fromDomainAttributes(object $entity): array
    {
        return OrderModelMapper::toModelAttributes($entity);
    }
}
