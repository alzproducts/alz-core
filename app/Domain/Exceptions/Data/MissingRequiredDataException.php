<?php

declare(strict_types=1);

namespace App\Domain\Exceptions\Data;

use Override;
use Throwable;

final class MissingRequiredDataException extends AbstractDataException
{
    public function __construct(
        public readonly string $dataType,
        public readonly string $operation,
        public readonly ?string $resolution = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct('Required data not available', previous: $previous);
    }

    #[Override]
    public function context(): array
    {
        return \array_filter([
            'data_type' => $this->dataType,
            'operation' => $this->operation,
            'resolution' => $this->resolution,
        ], static fn(?string $value): bool => $value !== null && $value !== '');
    }
}
