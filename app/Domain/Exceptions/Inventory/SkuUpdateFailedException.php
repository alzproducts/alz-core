<?php

declare(strict_types=1);

namespace App\Domain\Exceptions\Inventory;

use App\Domain\Exceptions\Infrastructure\AbstractInfrastructureException;
use Override;
use Throwable;

final class SkuUpdateFailedException extends AbstractInfrastructureException
{
    public function __construct(
        public readonly string $oldSku,
        public readonly string $newSku,
        public readonly string $failedSystem,
        public readonly string $reason,
        ?Throwable $previous = null,
    ) {
        parent::__construct('SKU update failed', previous: $previous);
    }

    #[Override]
    public function context(): array
    {
        return [
            'old_sku' => $this->oldSku,
            'new_sku' => $this->newSku,
            'failed_system' => $this->failedSystem,
            'reason' => $this->reason,
        ];
    }
}
