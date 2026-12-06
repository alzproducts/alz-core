<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Models\Auth;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * @property string $id
 * @property string $user_id
 * @property string $service
 * @property string $encrypted_key
 * @property string|null $added_by
 * @property string|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $last_used_at
 * @property CarbonImmutable|null $expires_at
 * @property bool $is_valid
 */
final class UserApiKeyModel extends Model
{
    use HasUuids;

    protected $table = 'public.user_api_keys';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'is_valid' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'last_used_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<ProfileModel, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(ProfileModel::class, 'user_id', 'id');
    }
}
