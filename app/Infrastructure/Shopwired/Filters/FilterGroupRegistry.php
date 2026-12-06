<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Filters;

use App\Domain\Catalog\Filters\ValueObjects\FilterGroupDefinition;

final readonly class FilterGroupRegistry
{
    /**
     * @param array<int, FilterGroupDefinition> $byOptionNo
     */
    private function __construct(
        private array $byOptionNo,
    ) {}

    /**
     * @param list<FilterGroupDefinition> $definitions
     */
    public static function fromDefinitions(array $definitions): self
    {
        $byOptionNo = [];

        foreach ($definitions as $definition) {
            $byOptionNo[$definition->optionNo] = $definition;
        }

        return new self($byOptionNo);
    }

    public function findByOptionNo(int $optionNo): ?FilterGroupDefinition
    {
        return $this->byOptionNo[$optionNo] ?? null;
    }

    public function has(int $optionNo): bool
    {
        return isset($this->byOptionNo[$optionNo]);
    }

    public function count(): int
    {
        return \count($this->byOptionNo);
    }
}
