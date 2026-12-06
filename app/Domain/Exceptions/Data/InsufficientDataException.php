<?php

declare(strict_types=1);

namespace App\Domain\Exceptions\Data;

use Override;

final class InsufficientDataException extends AbstractDataException
{
    public function __construct(
        public readonly string $entityType,
        public readonly string $requirement,
    ) {
        parent::__construct('Insufficient data for operation');
    }

    #[Override]
    public function context(): array
    {
        return ['entity_type' => $this->entityType, 'requirement' => $this->requirement];
    }
}
