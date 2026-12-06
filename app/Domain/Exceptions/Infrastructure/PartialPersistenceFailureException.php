<?php

declare(strict_types=1);

namespace App\Domain\Exceptions\Infrastructure;

use Override;

final class PartialPersistenceFailureException extends AbstractInfrastructureException
{
    /**
     * @param list<int|string> $failedReferences
     */
    public function __construct(
        public readonly int $succeeded,
        public readonly int $failed,
        public readonly array $failedReferences,
    ) {
        parent::__construct('Partial persistence failure');
    }

    #[Override]
    public function context(): array
    {
        return [
            'succeeded' => $this->succeeded,
            'failed' => $this->failed,
            'failed_references' => $this->failedReferences,
        ];
    }
}
