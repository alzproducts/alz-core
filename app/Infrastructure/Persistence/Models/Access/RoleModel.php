<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Models\Access;

use App\Infrastructure\Persistence\Models\Auth\ProfileModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Override;

/**
 * @property int $id
 * @property string $name
 * @property string|null $description
 * @property bool $is_active
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property string|null $added_by
 * @property string|null $updated_by
 * @property int $version
 */
final class RoleModel extends Model
{
    protected $table = 'access.roles';

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'version' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsToMany<ProfileModel, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(
            ProfileModel::class,
            'access.user_roles',
            'role_id',
            'user_id',
        );
    }

    /**
     * @return BelongsToMany<PermissionModel, $this>
     */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(
            PermissionModel::class,
            'access.role_permissions',
            'role_id',
            'permission_id',
        );
    }
}
