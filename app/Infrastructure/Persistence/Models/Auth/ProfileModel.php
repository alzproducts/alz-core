<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Models\Auth;

use App\Infrastructure\Persistence\Models\Access\DepartmentModel;
use App\Infrastructure\Persistence\Models\Access\PermissionModel;
use App\Infrastructure\Persistence\Models\Access\RoleModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;

/**
 * @property string $id
 * @property string $first_name
 * @property string|null $last_name
 * @property string|null $avatar_url
 * @property string $role
 * @property bool $is_approved
 * @property CarbonImmutable|null $last_sign_in
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class ProfileModel extends Model
{
    use HasUuids;

    protected $table = 'public.profiles';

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
            'is_approved' => 'boolean',
            'last_sign_in' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsToMany<RoleModel, $this>
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(
            RoleModel::class,
            'access.user_roles',
            'user_id',
            'role_id',
        );
    }

    /**
     * @return BelongsToMany<DepartmentModel, $this>
     */
    public function departments(): BelongsToMany
    {
        return $this->belongsToMany(
            DepartmentModel::class,
            'access.user_departments',
            'user_id',
            'department_id',
        );
    }

    /**
     * @return BelongsToMany<PermissionModel, $this>
     */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(
            PermissionModel::class,
            'access.user_permissions',
            'user_id',
            'permission_id',
        )->withPivot(['expires_at', 'reason']);
    }

    /**
     * @return HasMany<UserApiKeyModel, $this>
     */
    public function apiKeys(): HasMany
    {
        return $this->hasMany(UserApiKeyModel::class, 'user_id', 'id');
    }

}
