<?php

declare(strict_types=1);

namespace App\Application\Catalog\Commands;

use App\Domain\Catalog\CustomFields\Enums\CustomFieldGeneralSettingsField;
use App\Domain\Shared\Validation\Concerns\AssertsMergePatchColumnsTrait;

final readonly class SaveCustomFieldGeneralSettingsCommand
{
    use AssertsMergePatchColumnsTrait;

    /**
     * @param array<string, scalar>                 $valuesToSet
     * @param list<CustomFieldGeneralSettingsField> $columnsToClear
     */
    public function __construct(
        public array $valuesToSet,
        public array $columnsToClear,
    ) {
        self::assertMergePatchColumns(CustomFieldGeneralSettingsField::cases(), $valuesToSet, $columnsToClear);
    }
}
