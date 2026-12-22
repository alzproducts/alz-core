<?php

declare(strict_types=1);

namespace App\Application\Linnworks\DTOs;

use App\Domain\ValueObjects\Guid;

final readonly class ChannelSkuLinkDTO
{
    public function __construct(
        public ?Guid $stockItemId,
        public string $source,
        public string $subSource,
        public string $channelSku,
    ) {}
}
