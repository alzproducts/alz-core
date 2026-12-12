<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Models\BingAds;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * @property string $id
 * @property string $environment
 * @property string $encrypted_refresh_token
 * @property string $seed_token_sha256
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class BingAdsConnectionModel extends Model
{
    use HasUuids;

    protected $table = 'public.bing_ads_connections';

    protected $guarded = [];

    #[Override]
    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
