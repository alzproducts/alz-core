<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

use LogicException;

final class UnsupportedFieldException extends LogicException
{
    public function __construct(
        public readonly string $fieldName,
        public readonly string $entityType,
    ) {
        parent::__construct('Unsupported field for entity');
    }

    /**
     * @return array{field_name: string, entity_type: string}
     */
    public function context(): array
    {
        return [
            'field_name' => $this->fieldName,
            'entity_type' => $this->entityType,
        ];
    }
}
