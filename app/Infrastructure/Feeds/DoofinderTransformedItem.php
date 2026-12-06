<?php

declare(strict_types=1);

namespace App\Infrastructure\Feeds;

final readonly class DoofinderTransformedItem
{
    public function __construct(
        public string $xml,
        public bool $titleSubstituted,
    ) {}
}
