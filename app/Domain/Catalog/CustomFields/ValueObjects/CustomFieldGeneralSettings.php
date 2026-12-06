<?php

declare(strict_types=1);

namespace App\Domain\Catalog\CustomFields\ValueObjects;

use App\Domain\Catalog\CustomFields\Enums\CustomFieldValidationRule;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldValueSelectType;

final readonly class CustomFieldGeneralSettings
{
    public function __construct(
        public ?string $tooltip,
        public ?CustomFieldValueSelectType $selectType,
        public ?bool $suggestCommonData,
        public bool $adminOnly,
        public ?CustomFieldValidationRule $validationRule,
    ) {}
}
