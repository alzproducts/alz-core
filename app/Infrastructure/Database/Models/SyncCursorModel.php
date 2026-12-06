<?php

declare(strict_types=1);

namespace App\Infrastructure\Database\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * @property string $id
 * @property string $sync_type
 * @property CarbonImmutable $cursor_value
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class SyncCursorModel extends Model
{
    use HasUuids;

    protected $table = 'public.sync_cursors';

    protected $guarded = [];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    public $incrementing = false;

    protected $keyType = 'string';

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'cursor_value' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
