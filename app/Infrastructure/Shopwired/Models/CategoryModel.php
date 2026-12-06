<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Models;

use App\Domain\Catalog\Category\ValueObjects\Category;
use App\Domain\Catalog\Category\ValueObjects\CategoryImage;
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
 * @property string|null $description2
 * @property string $slug
 * @property string $url
 * @property bool $active
 * @property bool $featured
 * @property bool $trade_only
 * @property int $sort_order
 * @property string|null $meta_title
 * @property string|null $meta_description
 * @property string|null $meta_keywords
 * @property bool $meta_no_index
 * @property string|null $image_url
 * @property list<int> $parent_ids
 * @property array<string, mixed> $custom_fields
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 *
 * @implements EloquentDomainMappableInterface<Category>
 */
final class CategoryModel extends Model implements EloquentDomainMappableInterface
{
    use HasUuids;

    protected $table = 'shopwired.categories';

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
            'trade_only' => 'boolean',
            'sort_order' => 'integer',
            'meta_no_index' => 'boolean',
            'parent_ids' => 'array',
            'custom_fields' => 'array',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function toDomain(): Category
    {
        return new Category(
            id: $this->external_id,
            createdAt: $this->shopwired_created_at->toDateTimeImmutable(),
            title: $this->title,
            description: $this->description,
            description2: $this->description2,
            slug: $this->slug,
            url: $this->url,
            active: $this->active,
            featured: $this->featured,
            tradeOnly: $this->trade_only,
            sortOrder: $this->sort_order,
            metaTitle: $this->meta_title,
            metaDescription: $this->meta_description,
            metaKeywords: $this->meta_keywords,
            metaNoIndex: $this->meta_no_index,
            image: $this->image_url !== null ? new CategoryImage($this->image_url) : null,
            ancestorIdsNearestFirst: $this->parent_ids,
            customFields: $this->custom_fields,
        );
    }

    /**
     * @param Category $entity
     *
     * @return array<string, mixed>
     */
    public static function fromDomainAttributes(object $entity): array
    {
        /** @var Category $entity */
        return [
            'shopwired_created_at' => $entity->createdAt,
            'title' => $entity->title,
            'description' => $entity->description,
            'description2' => $entity->description2,
            'slug' => $entity->slug,
            'url' => $entity->url,
            'active' => $entity->active,
            'featured' => $entity->featured,
            'trade_only' => $entity->tradeOnly,
            'sort_order' => $entity->sortOrder,
            'meta_title' => $entity->metaTitle,
            'meta_description' => $entity->metaDescription,
            'meta_keywords' => $entity->metaKeywords,
            'meta_no_index' => $entity->metaNoIndex,
            'image_url' => $entity->image?->url,
            'parent_ids' => $entity->ancestorIdsNearestFirst,
            'custom_fields' => $entity->customFields,
        ];
    }
}
