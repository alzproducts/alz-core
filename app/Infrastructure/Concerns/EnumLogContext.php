<?php

declare(strict_types=1);

namespace App\Infrastructure\Concerns;

final readonly class EnumLogContext
{
    public function __construct(
        public int $externalId,
        public string $fieldName,
    ) {}
}
