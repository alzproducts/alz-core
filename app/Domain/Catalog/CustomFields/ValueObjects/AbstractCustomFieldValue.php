<?php

declare(strict_types=1);

namespace App\Domain\Catalog\CustomFields\ValueObjects;

use App\Domain\Catalog\CustomFields\Enums\CustomFieldType;
use DateTimeImmutable;

abstract readonly class AbstractCustomFieldValue
{
    public function __construct(
        public ConfiguredFieldDefinition $definition,
    ) {}

    /**
     * @return string|bool|DateTimeImmutable|list<string>|list<int>|null
     */
    abstract public function rawValue(): string|bool|array|DateTimeImmutable|null;

    public function name(): string
    {
        return $this->definition->base->name;
    }

    public function label(): ?string
    {
        return $this->definition->base->label;
    }

    public function type(): CustomFieldType
    {
        return $this->definition->base->type;
    }
}
