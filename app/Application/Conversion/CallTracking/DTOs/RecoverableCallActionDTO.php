<?php

declare(strict_types=1);

namespace App\Application\Conversion\CallTracking\DTOs;

use App\Application\Conversion\Enums\AdPlatform;

final readonly class RecoverableCallActionDTO
{
    public function __construct(
        public string $actionId,
        public string $visitId,
        public AdPlatform $platform,
        public ?string $callerPhone,
    ) {}
}
