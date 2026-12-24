<?php

declare(strict_types=1);

namespace App\Infrastructure\Operations\Models;

use App\Application\Inventory\Enums\SkuChangeStatus;
use App\Domain\Inventory\Enums\SkuUpdateReason;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * @property string $id
 * @property string $old_sku
 * @property string $new_sku
 * @property string $reason
 * @property SkuChangeStatus $status
 * @property string|null $error_message
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable|null $completed_at
 */
final class SkuChangeModel extends Model
{
    use HasUuids;

    protected $table = 'operations.sku_changes';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'old_sku',
        'new_sku',
        'reason',
        'status',
        'error_message',
        'completed_at',
    ];

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'reason' => SkuUpdateReason::class,
            'status' => SkuChangeStatus::class,
            'created_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
        ];
    }
}
