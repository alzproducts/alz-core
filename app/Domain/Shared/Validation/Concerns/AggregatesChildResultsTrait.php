<?php

declare(strict_types=1);

namespace App\Domain\Shared\Validation\Concerns;

use App\Domain\Shared\Validation\Contracts\DescribableValidationResultInterface;

trait AggregatesChildResultsTrait
{
    use ThrowsOnValidationFailureTrait;

    /** @return array<string, DescribableValidationResultInterface> */
    abstract protected function childResults(): array;

    public function passed(): bool
    {
        return \array_all($this->childResults(), static fn(DescribableValidationResultInterface $result) => ! $result->failed());
    }

    public function failed(): bool
    {
        return ! $this->passed();
    }

    public function reason(): string
    {
        $reasons = [];

        foreach ($this->childResults() as $result) {
            if ($result->failed()) {
                $reasons[] = $result->reason();
            }
        }

        return \implode('; ', $reasons);
    }

    /** @return array<string, mixed> */
    public function context(): array
    {
        $context = [];

        foreach ($this->childResults() as $name => $result) {
            if ($result->failed()) {
                $context[$name] = $result->context();
            }
        }

        return $context;
    }
}
