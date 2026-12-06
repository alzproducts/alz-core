<?php

declare(strict_types=1);

namespace App\Application\Catalog\Commands;

use App\Domain\Catalog\CustomFields\Enums\CustomFieldProductSettingsField;
use App\Domain\Shared\Validation\Concerns\AssertsMergePatchColumnsTrait;

final readonly class SaveCustomFieldProductSettingsCommand
{
    use AssertsMergePatchColumnsTrait;

    /**
     * @param array<string, scalar>                 $valuesToSet
     * @param list<CustomFieldProductSettingsField> $columnsToClear
     */
    public function __construct(
        public array $valuesToSet,
        public array $columnsToClear,
    ) {
        self::assertMergePatchColumns(CustomFieldProductSettingsField::cases(), $valuesToSet, $columnsToClear);
    }
}
