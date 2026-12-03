<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Models;

use App\Application\Linnworks\DTOs\LinnworksOrderRefundHeaderDTO;
use App\Infrastructure\Concerns\AutoDomainMappingTrait;
use App\Infrastructure\Contracts\EloquentDomainMappableInterface;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * Eloquent model for linnworks.order_refund_headers, every row and column of Linnworks' [Order].[Order_Refund_Header].
 *
 * @property string $id Internal UUID
 * @property int $pk_refund_header_id
 * @property string $fk_order_id
 * @property CarbonImmutable $created_date
 * @property CarbonImmutable|null $last_actioned_date
 * @property int $num_order_id
 * @property string $order_source
 * @property string $order_sub_source
 * @property int $status
 * @property string|null $sub_status
 * @property string|null $external_reference
 * @property bool $actioned
 * @property string|null $amount
 * @property string|null $currency
 * @property bool|null $channel_initiated
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 *
 * @implements EloquentDomainMappableInterface<LinnworksOrderRefundHeaderDTO>
 */
final class LinnworksOrderRefundHeaderModel extends Model implements EloquentDomainMappableInterface
{
    use AutoDomainMappingTrait;
    use HasUuids;

    protected $table = 'linnworks.order_refund_headers';

    protected $guarded = [];

    // intentional: Linnworks dates carry fractional seconds; the default format would truncate them.
    protected $dateFormat = 'Y-m-d H:i:s.u';

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'pk_refund_header_id' => 'integer',
            'created_date' => 'immutable_datetime',
            'last_actioned_date' => 'immutable_datetime',
            'num_order_id' => 'integer',
            'status' => 'integer',
            'actioned' => 'boolean',
            'channel_initiated' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    protected function domainClass(): string
    {
        return LinnworksOrderRefundHeaderDTO::class;
    }
}
