<?php

declare(strict_types=1);

namespace App\Domain\Exceptions\Api;

use App\Domain\Access\Enums\ThirdPartyService;
use Override;

final class MissingApiKeyException extends PermanentApiFailure
{
    public function __construct(
        public readonly ThirdPartyService $service,
    ) {
        parent::__construct(
            $service->value,
            'No API key configured for this service',
        );
    }

    #[Override]
    public function context(): array
    {
        return [
            ...parent::context(),
            'service' => $this->service->value,
        ];
    }
}
