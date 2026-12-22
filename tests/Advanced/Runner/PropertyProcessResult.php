<?php

declare(strict_types=1);

namespace Tests\Advanced\Runner;

final readonly class PropertyProcessResult
{
    /**
     * @param int|null $exitCode null when the time cap cut the process
     * @param list<PropertyResult> $properties
     */
    public function __construct(
        public ?int $exitCode,
        public array $properties,
    ) {}

    /**
     * @return list<PropertyResult>
     */
    public function failed(): array
    {
        return \array_values(\array_filter($this->properties, static fn(PropertyResult $property): bool => $property->failure !== null));
    }
}
