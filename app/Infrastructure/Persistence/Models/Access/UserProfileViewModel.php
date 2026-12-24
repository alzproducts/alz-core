<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Models\Access;

use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * @property string $id
 * @property bool $is_approved
 * @property string|null $role_name
 */
final class UserProfileViewModel extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'public.user_profiles';

    protected $keyType = 'string';

    #[Override]
    protected function casts(): array
    {
        return ['is_approved' => 'boolean'];
    }
}
