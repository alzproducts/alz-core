<?php

declare(strict_types=1);

namespace App\Domain\Catalog\CustomFields\Enums;

use App\Domain\Shared\Validation\Contracts\ClearableColumnInterface;

enum CustomFieldGeneralSettingsField: string implements ClearableColumnInterface
{
    case Tooltip = 'tooltip';
    case SelectType = 'select_type';
    case SuggestCommonData = 'suggest_common_data';
    case AdminOnly = 'admin_only';
    case ValidationRule = 'field_validation_rule';

    public function isClearable(): bool
    {
        return match ($this) {
            self::Tooltip,
            self::SelectType,
            self::SuggestCommonData,
            self::ValidationRule => true,
            self::AdminOnly => false,
        };
    }
}
