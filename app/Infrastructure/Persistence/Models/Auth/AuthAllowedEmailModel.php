<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Models\Auth;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * @property string $id
 * @property string $email
 * @property string|null $added_by
 * @property CarbonImmutable|null $created_at
 */
final class AuthAllowedEmailModel extends Model
{
    use HasUuids;

    protected $table = 'public.auth_allowed_emails';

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
            'created_at' => 'immutable_datetime',
        ];
    }

}
