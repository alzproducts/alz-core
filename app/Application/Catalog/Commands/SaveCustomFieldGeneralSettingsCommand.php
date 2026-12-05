<?php

declare(strict_types=1);

namespace App\Application\Catalog\Commands;

use App\Domain\Catalog\CustomFields\Enums\CustomFieldGeneralSettingsField;
use Webmozart\Assert\Assert;

final readonly class SaveCustomFieldGeneralSettingsCommand
{
    /**
     * @param array<string, scalar>                 $valuesToSet
     * @param list<CustomFieldGeneralSettingsField> $columnsToClear
     */
    public function __construct(
        public array $valuesToSet,
        public array $columnsToClear,
    ) {
        $validColumns = \array_map(
            static fn(CustomFieldGeneralSettingsField $c): string => $c->value,
            CustomFieldGeneralSettingsField::cases(),
        );

        Assert::allOneOf(
            \array_keys($valuesToSet),
            $validColumns,
            'Unknown column in valuesToSet: %s.',
        );

        $clearedColumnNames = \array_map(
            static fn(CustomFieldGeneralSettingsField $c): string => $c->value,
            $columnsToClear,
        );

        Assert::isEmpty(
            \array_intersect(\array_keys($valuesToSet), $clearedColumnNames),
            'A column cannot appear in both valuesToSet and columnsToClear.',
        );

        Assert::allTrue(
            \array_map(
                static fn(CustomFieldGeneralSettingsField $c): bool => $c->isClearable(),
                $columnsToClear,
            ),
            'Only clearable columns may appear in columnsToClear.',
        );
    }
}
