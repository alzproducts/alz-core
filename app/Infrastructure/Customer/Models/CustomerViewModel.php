<?php

declare(strict_types=1);

namespace App\Infrastructure\Customer\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * @property string $id
 * @property int $external_id
 * @property string $email
 * @property string $first_name
 * @property string $last_name
 * @property bool $is_trade
 * @property bool $is_active
 * @property CarbonImmutable $created_at
 */
final class CustomerViewModel extends Model
{
    protected $table = 'catalog.customers_view';

    public $timestamps = false;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'external_id' => 'integer',
            'is_trade' => 'boolean',
            'is_active' => 'boolean',
            'created_at' => 'immutable_datetime',
        ];
    }
}
