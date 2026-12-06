<?php

declare(strict_types=1);

namespace App\Infrastructure\Ingest\Checkout\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * @property string $id
 * @property string $ip_address
 * @property string $user_agent
 * @property string $basket_total
 * @property string|null $shipping_method_id
 * @property CarbonImmutable|null $delivery_date
 * @property string|null $gift_note
 * @property array<string, mixed>|null $vat_relief
 * @property CarbonImmutable $created_at
 */
final class BasketSnapshotModel extends Model
{
    use HasUuids;

    protected $table = 'checkout.basket_snapshots';

    public $incrementing = false;

    protected $keyType = 'string';

    public const UPDATED_AT = null;

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'vat_relief' => 'array',
            'delivery_date' => 'immutable_date',
            'basket_total' => 'decimal:2',
            'created_at' => 'immutable_datetime',
        ];
    }
}
