<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Models;

use App\Domain\Catalog\Brand\ValueObjects\Brand;
use App\Domain\Catalog\Brand\ValueObjects\BrandImage;
use App\Infrastructure\Contracts\EloquentDomainMappableInterface;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * @property string $id
 * @property int $external_id
 * @property CarbonImmutable $shopwired_created_at
 * @property string $title
 * @property string|null $description
 * @property string $slug
 * @property string $url
 * @property bool $active
 * @property bool $featured
 * @property int $sort_order
 * @property string|null $meta_title
 * @property string|null $meta_description
 * @property string|null $meta_keywords
 * @property string|null $image_url
 * @property array<string, mixed> $custom_fields
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 *
 * @implements EloquentDomainMappableInterface<Brand>
 */
final class BrandModel extends Model implements EloquentDomainMappableInterface
{
    use HasUuids;

    protected $table = 'shopwired.brands';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'external_id' => 'integer',
            'shopwired_created_at' => 'immutable_datetime',
            'active' => 'boolean',
            'featured' => 'boolean',
            'sort_order' => 'integer',
            'custom_fields' => 'array',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function toDomain(): Brand
    {
        return new Brand(
            id: $this->external_id,
            createdAt: $this->shopwired_created_at->toDateTimeImmutable(),
            title: $this->title,
            description: $this->description,
            slug: $this->slug,
            url: $this->url,
            active: $this->active,
            featured: $this->featured,
            sortOrder: $this->sort_order,
            metaTitle: $this->meta_title,
            metaKeywords: $this->meta_keywords,
            metaDescription: $this->meta_description,
            image: $this->image_url !== null ? new BrandImage($this->image_url) : null,
            customFields: $this->custom_fields,
        );
    }

    /**
     * @param Brand $entity
     *
     * @return array<string, mixed>
     */
    public static function fromDomainAttributes(object $entity): array
    {
        /** @var Brand $entity */
        return [
            'shopwired_created_at' => $entity->createdAt,
            'title' => $entity->title,
            'description' => $entity->description,
            'slug' => $entity->slug,
            'url' => $entity->url,
            'active' => $entity->active,
            'featured' => $entity->featured,
            'sort_order' => $entity->sortOrder,
            'meta_title' => $entity->metaTitle,
            'meta_description' => $entity->metaDescription,
            'meta_keywords' => $entity->metaKeywords,
            'image_url' => $entity->image?->url,
            'custom_fields' => $entity->customFields,
        ];
    }
}
