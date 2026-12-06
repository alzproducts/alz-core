<?php

declare(strict_types=1);

namespace App\Domain\Exceptions\Data;

use Override;

final class InvalidGtinException extends AbstractDataException
{
    public function __construct(
        public readonly string $value,
        public readonly string $reason,
    ) {
        parent::__construct('Invalid GTIN');
    }

    #[Override]
    public function context(): array
    {
        return ['value' => $this->value, 'reason' => $this->reason];
    }
}
