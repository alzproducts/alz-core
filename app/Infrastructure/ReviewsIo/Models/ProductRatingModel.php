<?php

declare(strict_types=1);

namespace App\Infrastructure\ReviewsIo\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * @property string $id
 * @property string $sku
 * @property float|null $average_rating
 * @property int $num_ratings
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class ProductRatingModel extends Model
{
    use HasUuids;

    protected $table = 'reviews_io.product_ratings';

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
            'average_rating' => 'float',
            'num_ratings' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
