<?php

declare(strict_types=1);

namespace App\Domain\Catalog\CustomFields\Exceptions;

use App\Domain\Catalog\CustomFields\Enums\CustomFieldItemType;
use App\Domain\Exceptions\AbstractDomainException;
use Override;

final class AdminOnlyCustomFieldWriteException extends AbstractDomainException
{
    public function __construct(
        public readonly string $fieldName,
        public readonly CustomFieldItemType $itemType,
    ) {
        parent::__construct('Insufficient role.');
    }

    #[Override]
    public function context(): array
    {
        return [
            'field_name' => $this->fieldName,
            'item_type' => $this->itemType->value,
        ];
    }
}
