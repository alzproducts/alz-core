<?php

declare(strict_types=1);

namespace Database\Seeders\OrderSlice;

final readonly class EdgeCaseOrder
{
    public function __construct(
        public EdgeCase $case,
        public ExpectedOutcome $expectedOutcome,
        public OrderSpec $order,
        public ?OrderSpec $superseded = null,
    ) {}
}
