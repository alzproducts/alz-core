<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Shared\Validation\Concerns;

use App\Application\Catalog\Commands\SaveCustomFieldGeneralSettingsCommand;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldGeneralSettingsField;
use App\Domain\Shared\Validation\Concerns\AssertsMergePatchColumnsTrait;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webmozart\Assert\InvalidArgumentException;

#[CoversTrait(AssertsMergePatchColumnsTrait::class)]
final class AssertsMergePatchColumnsTraitTest extends TestCase
{
    #[Test]
    public function accepts_known_set_columns_and_clearable_cleared_columns(): void
    {
        $command = new SaveCustomFieldGeneralSettingsCommand(
            valuesToSet: ['admin_only' => true],
            columnsToClear: [CustomFieldGeneralSettingsField::Tooltip],
        );

        self::assertSame(['admin_only' => true], $command->valuesToSet);
    }

    #[Test]
    public function rejects_an_unknown_column_in_values_to_set(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown column in valuesToSet');

        new SaveCustomFieldGeneralSettingsCommand(valuesToSet: ['bogus' => 'x'], columnsToClear: []);
    }

    #[Test]
    public function rejects_a_column_both_set_and_cleared(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('A column cannot appear in both valuesToSet and columnsToClear.');

        new SaveCustomFieldGeneralSettingsCommand(
            valuesToSet: ['tooltip' => 'Help'],
            columnsToClear: [CustomFieldGeneralSettingsField::Tooltip],
        );
    }

    #[Test]
    public function rejects_clearing_a_non_clearable_column(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Only clearable columns may appear in columnsToClear.');

        new SaveCustomFieldGeneralSettingsCommand(
            valuesToSet: [],
            columnsToClear: [CustomFieldGeneralSettingsField::AdminOnly],
        );
    }
}
