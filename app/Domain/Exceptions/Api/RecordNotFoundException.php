<?php

declare(strict_types=1);

namespace App\Domain\Exceptions\Api;

use App\Domain\Exceptions\Contracts\NotFoundExceptionInterface;
use Throwable;

final class RecordNotFoundException extends TransientApiFailure implements NotFoundExceptionInterface
{
    public function __construct(
        public readonly string $resourceType,
        public readonly int|string $resourceId,
        ?int $retryAfter = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct(
            serviceName: 'Database',
            retryAfter: $retryAfter,
            message: 'Record not found in database',
            previous: $previous,
        );
    }

    public function context(): array
    {
        return [
            ...parent::context(),
            'resource_type' => $this->resourceType,
            'resource_id' => $this->resourceId,
        ];
    }
}
