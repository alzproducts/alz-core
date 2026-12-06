<?php

declare(strict_types=1);

namespace App\Domain\Catalog\CustomFields\Enums;

enum CustomFieldType: string
{
    case Text = 'text';

    case Toggle = 'toggle';

    case Choice = 'choice';

    case List = 'list';

    case Date = 'date';

    case DateTime = 'date_time';

    case ValueList = 'value_list';

    case ProductList = 'product_list';

    public function requiresAllowedValues(): bool
    {
        return $this === self::Choice || $this === self::List;
    }

    public function isArrayType(): bool
    {
        return $this === self::ValueList || $this === self::ProductList;
    }

    public function isStringType(): bool
    {
        return $this === self::Text || $this === self::Choice || $this === self::List;
    }

    public function isBooleanType(): bool
    {
        return $this === self::Toggle;
    }

    public function isDateType(): bool
    {
        return $this === self::Date || $this === self::DateTime;
    }
}
