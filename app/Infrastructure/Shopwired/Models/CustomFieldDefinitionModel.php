<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Models;

use App\Domain\Catalog\CustomFields\Enums\CustomFieldItemType;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldType;
use App\Domain\Catalog\CustomFields\ValueObjects\ConfiguredFieldDefinition;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldDefinition;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldGeneralSettings;
use App\Domain\Catalog\CustomFields\ValueObjects\ProductFieldSettings;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Catalog\CustomFields\Models\CustomFieldGeneralSettingsModel;
use App\Infrastructure\Catalog\CustomFields\Models\CustomFieldProductSettingsModel;
use App\Infrastructure\Contracts\EloquentDomainMappableInterface;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Override;
use Webmozart\Assert\Assert;

/**
 * @property string $id
 * @property int $external_id
 * @property string $name
 * @property CustomFieldType $type
 * @property string|null $label
 * @property CustomFieldItemType $item_type
 * @property int|null $sort_order
 * @property array<int, string>|null $allowed_values
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 *
 * @implements EloquentDomainMappableInterface<CustomFieldDefinition>
 */
final class CustomFieldDefinitionModel extends Model implements EloquentDomainMappableInterface
{
    use HasUuids;

    protected $table = 'shopwired.custom_field_definitions';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'external_id' => 'integer',
            'type' => CustomFieldType::class,
            'item_type' => CustomFieldItemType::class,
            'sort_order' => 'integer',
            'allowed_values' => 'array',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasOne<CustomFieldGeneralSettingsModel, $this>
     */
    public function generalSettings(): HasOne
    {
        return $this->hasOne(CustomFieldGeneralSettingsModel::class, 'custom_field_definition_id', 'id');
    }

    /**
     * @return HasOne<CustomFieldProductSettingsModel, $this>
     */
    public function productSettings(): HasOne
    {
        return $this->hasOne(CustomFieldProductSettingsModel::class, 'custom_field_definition_id', 'id');
    }

    public function toDomain(): CustomFieldDefinition
    {
        return new CustomFieldDefinition(
            shopwiredId: $this->external_id,
            name: $this->name,
            type: $this->type,
            label: $this->label,
            itemType: $this->item_type,
            sortOrder: $this->sort_order,
            allowedValues: $this->allowed_values !== null ? \array_values($this->allowed_values) : null,
        );
    }

    public function toConfiguredDomain(): ConfiguredFieldDefinition
    {
        $base = $this->toDomain();

        return new ConfiguredFieldDefinition(
            internalId: Uuid::fromTrusted($this->id),
            base: $base,
            generalSettings: $this->resolveGeneralSettings(),
            productSettings: $this->resolveProductSettings($base),
        );
    }

    private function resolveGeneralSettings(): ?CustomFieldGeneralSettings
    {
        Assert::true(
            $this->relationLoaded('generalSettings'),
            'generalSettings relation must be eager-loaded before calling toConfiguredDomain()',
        );

        $model = $this->generalSettings;

        return $model instanceof CustomFieldGeneralSettingsModel ? $model->toDomain() : null;
    }

    private function resolveProductSettings(CustomFieldDefinition $base): ?ProductFieldSettings
    {
        if (! $base->isProductField()) {
            return null;
        }

        Assert::true(
            $this->relationLoaded('productSettings'),
            'productSettings relation must be eager-loaded before calling toConfiguredDomain() on a product-type field',
        );

        $model = $this->productSettings;

        return $model instanceof CustomFieldProductSettingsModel ? $model->toDomain() : null;
    }

    /**
     * @param CustomFieldDefinition $entity
     *
     * @return array<string, mixed>
     */
    public static function fromDomainAttributes(object $entity): array
    {
        /** @var CustomFieldDefinition $entity */
        return [
            'name' => $entity->name,
            'type' => $entity->type->value,
            'label' => $entity->label,
            'item_type' => $entity->itemType->value,
            'sort_order' => $entity->sortOrder,
            'allowed_values' => $entity->allowedValues,
        ];
    }
}
