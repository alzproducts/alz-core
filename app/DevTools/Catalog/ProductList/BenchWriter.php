<?php

declare(strict_types=1);

namespace App\DevTools\Catalog\ProductList;

final readonly class BenchWriter
{
    private function __construct(
        public BenchWriteKind $kind,
        public ?float $intervalSeconds,
        public float $startDelaySeconds,
    ) {}

    public static function every(BenchWriteKind $kind, float $intervalSeconds, float $startDelaySeconds): self
    {
        return new self($kind, $intervalSeconds, $startDelaySeconds);
    }

    public static function once(BenchWriteKind $kind, float $startDelaySeconds): self
    {
        return new self($kind, null, $startDelaySeconds);
    }

    public function describe(): string
    {
        $schedule = $this->intervalSeconds === null ? 'once' : "every {$this->intervalSeconds}s";

        return "{$this->kind->value}: {$schedule}, first after {$this->startDelaySeconds}s";
    }
}
