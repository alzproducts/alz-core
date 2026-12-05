<?php

declare(strict_types=1);

namespace App\Domain\Exceptions\Api;

use App\Domain\Exceptions\Contracts\NotFoundExceptionInterface;
use Override;
use Throwable;

final class ResourceNotFoundException extends PermanentApiFailure implements NotFoundExceptionInterface
{
    public const string UNKNOWN_RESOURCE_TYPE = 'unknown';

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

    public static function atEndpoint(string $serviceName, string $endpoint, ?Throwable $previous = null): self
    {
        return new self($serviceName, self::UNKNOWN_RESOURCE_TYPE, $endpoint, $previous);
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
