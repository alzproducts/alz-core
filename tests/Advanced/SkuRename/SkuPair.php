<?php

declare(strict_types=1);

namespace Tests\Advanced\SkuRename;

final readonly class SkuPair
{
    public function __construct(
        public string $linnworks,
        public string $shopwired,
    ) {}

    public function isInStep(): bool
    {
        return $this->linnworks === $this->shopwired;
    }

    public function equals(self $other): bool
    {
        return $this->linnworks === $other->linnworks && $this->shopwired === $other->shopwired;
    }
}
