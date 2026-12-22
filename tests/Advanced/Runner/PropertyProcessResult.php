<?php

declare(strict_types=1);

namespace Tests\Advanced\Runner;

final readonly class PropertyProcessResult
{
    /**
     * @param int|null $exitCode null when the time cap cut the process
     * @param bool $finished false when the process died before every property had run
     * @param list<PropertyResult> $properties
     */
    public function __construct(
        public ?int $exitCode,
        public bool $finished,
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
