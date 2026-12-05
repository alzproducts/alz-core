<?php

declare(strict_types=1);

namespace App\Infrastructure\ClickUp\Responses;

use Spatie\LaravelData\Data;

final class StatusSubResponse extends Data
{
    public function __construct(
        public readonly string $status,
        public readonly ?string $color = null,
    ) {}
}
