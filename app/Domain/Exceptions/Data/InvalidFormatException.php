<?php

declare(strict_types=1);

namespace App\Domain\Exceptions\Data;

use Override;

final class InvalidFormatException extends AbstractDataException
{
    public function __construct(
        public readonly string $field,
        public readonly string $value,
    ) {
        parent::__construct('Invalid format');
    }

    #[Override]
    public function context(): array
    {
        return ['field' => $this->field, 'value' => $this->value];
    }
}
