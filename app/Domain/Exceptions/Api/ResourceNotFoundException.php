<?php

declare(strict_types=1);

namespace App\Domain\Exceptions\Api;

use App\Domain\Exceptions\Contracts\NotFoundExceptionInterface;
use Override;
use Throwable;

final class ResourceNotFoundException extends PermanentApiFailure implements NotFoundExceptionInterface
{
    public function __construct(
        string $serviceName,
        public readonly string $resourceType,
        public readonly int|string $resourceId,
        ?Throwable $previous = null,
    ) {
        parent::__construct(
            $serviceName,
            'Resource not found in external service',
            $previous,
        );
    }

    #[Override]
    public function context(): array
    {
        return [
            ...parent::context(),
            'resource_type' => $this->resourceType,
            'resource_id' => $this->resourceId,
        ];
    }
}
