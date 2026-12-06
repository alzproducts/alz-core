<?php

declare(strict_types=1);

namespace App\Infrastructure\ClickUp;

final readonly class ClickUpConfig
{
    public function __construct(
        public string $baseUrl,
        public int $timeoutSeconds,
    ) {}
}
