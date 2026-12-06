<?php

declare(strict_types=1);

namespace App\Domain\Exceptions\Api;

use App\Domain\Exceptions\AbstractDomainException;
use Override;

final class PartialBatchFailureException extends AbstractDomainException
{
    /**
     * @param list<AbstractApiException> $failures
     */
    public function __construct(
        public readonly array $failures,
        public readonly string $serviceName,
    ) {
        parent::__construct('Partial batch failure');
    }

    #[Override]
    public function context(): array
    {
        return [
            'service_name' => $this->serviceName,
            'failure_count' => \count($this->failures),
        ];
    }
}
