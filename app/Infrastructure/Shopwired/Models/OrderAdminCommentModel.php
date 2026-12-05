<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Models;

use App\Domain\Catalog\Order\ValueObjects\OrderAdminComment;
use App\Infrastructure\Concerns\AutoDomainMappingTrait;
use App\Infrastructure\Contracts\EloquentDomainMappableInterface;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * @property string $id
 * @property string $order_id
 * @property int $order_external_id
 * @property int $external_id
 * @property string $content
 * @property int|null $status_id
 * @property CarbonImmutable|null $created_at_shopwired
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 *
 * @implements EloquentDomainMappableInterface<OrderAdminComment>
 */
final class OrderAdminCommentModel extends Model implements EloquentDomainMappableInterface
{
    use AutoDomainMappingTrait;
    use HasUuids;

    protected $table = 'shopwired.order_admin_comments';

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
            'external_id' => 'integer',
            'order_external_id' => 'integer',
            'status_id' => 'integer',
            'created_at_shopwired' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<OrderModel, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(OrderModel::class, 'order_id', 'id');
    }

    protected function domainClass(): string
    {
        return OrderAdminComment::class;
    }

    public function toDomain(): OrderAdminComment
    {
        return new OrderAdminComment(
            externalId: $this->external_id,
            content: $this->content,
            createdAt: $this->created_at_shopwired ?? new DateTimeImmutable(),
            statusId: $this->status_id,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function fromDomainAttributes(object $entity): array
    {
        /** @var OrderAdminComment $entity */
        return [
            'external_id' => $entity->externalId,
            'content' => $entity->content,
            'created_at_shopwired' => $entity->createdAt,
            'status_id' => $entity->statusId,
        ];
    }
}
