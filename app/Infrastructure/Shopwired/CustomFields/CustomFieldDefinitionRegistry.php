<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\CustomFields;

use App\Domain\Catalog\CustomFields\Enums\CustomFieldItemType;
use App\Domain\Catalog\CustomFields\ValueObjects\ConfiguredFieldDefinition;

final readonly class CustomFieldDefinitionRegistry
{
    /**
     * @param array<string, ConfiguredFieldDefinition> $byName
     */
    private function __construct(
        private array $byName,
    ) {}

    /**
     * @param list<ConfiguredFieldDefinition> $definitions
     */
    public static function forItemType(array $definitions, CustomFieldItemType $itemType): self
    {
        $byName = [];

        foreach ($definitions as $definition) {
            if ($definition->base->itemType === $itemType) {
                $byName[$definition->base->name] = $definition;
            }
        }

        return new self($byName);
    }

    public function findByName(string $name): ?ConfiguredFieldDefinition
    {
        return $this->byName[$name] ?? null;
    }

    public function has(string $name): bool
    {
        return isset($this->byName[$name]);
    }

    /**
     * @return list<ConfiguredFieldDefinition>
     */
    public function definitions(): array
    {
        return \array_values($this->byName);
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return \array_keys($this->byName);
    }

    public function count(): int
    {
        return \count($this->byName);
    }
}
