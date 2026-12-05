<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * @property string $id
 * @property int $subject_id
 * @property string $topic
 * @property int $webhook_id
 * @property CarbonImmutable $event_time
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class WebhookEventLogModel extends Model
{
    use HasUuids;

    protected $table = 'shopwired.webhook_events';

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
            'subject_id' => 'integer',
            'webhook_id' => 'integer',
            'event_time' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
