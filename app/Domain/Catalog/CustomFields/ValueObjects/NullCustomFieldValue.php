<?php

declare(strict_types=1);

namespace App\Domain\Catalog\CustomFields\ValueObjects;

final readonly class NullCustomFieldValue extends AbstractCustomFieldValue
{
    public function rawValue(): null
    {
        return null;
    }
}
