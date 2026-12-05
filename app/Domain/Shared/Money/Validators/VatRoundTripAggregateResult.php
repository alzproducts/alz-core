<?php

declare(strict_types=1);

namespace App\Domain\Shared\Money\Validators;

use App\Domain\Shared\Validation\Concerns\AggregatesChildResultsTrait;
use App\Domain\Shared\Validation\Contracts\DescribableValidationResultInterface;

final readonly class VatRoundTripAggregateResult implements DescribableValidationResultInterface
{
    use AggregatesChildResultsTrait;

    /** @param array<string, VatRoundTripResult> $results */
    public function __construct(
        private array $results,
    ) {}

    /** @return array<string, VatRoundTripResult> */
    protected function childResults(): array
    {
        return $this->results;
    }
}
