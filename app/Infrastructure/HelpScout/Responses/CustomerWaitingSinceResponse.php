<?php

declare(strict_types=1);

namespace App\Infrastructure\HelpScout\Responses;

use Spatie\LaravelData\Data;

final class CustomerWaitingSinceResponse extends Data
{
    public function __construct(
        public readonly string $time,
        public readonly string $friendly,
    ) {}
}
