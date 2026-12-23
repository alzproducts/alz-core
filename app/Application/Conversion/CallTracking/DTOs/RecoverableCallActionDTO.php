<?php

declare(strict_types=1);

namespace App\Application\Conversion\CallTracking\DTOs;

use App\Application\Contracts\RecoverableActionInterface;
use App\Application\Conversion\Enums\AdPlatform;
use Override;

final readonly class RecoverableCallActionDTO implements RecoverableActionInterface
{
    public function __construct(
        public string $actionId,
        public string $visitId,
        public AdPlatform $platform,
        public ?string $callerPhone,
    ) {}

    /**
     * @return array{action_id: string, visit_id: string, platform: string}
     */
    #[Override]
    public function logContext(): array
    {
        return [
            'action_id' => $this->actionId,
            'visit_id' => $this->visitId,
            'platform' => $this->platform->value,
        ];
    }
}
