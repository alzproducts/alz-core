<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Catalog\CustomFields\Enums;

use App\Domain\Catalog\CustomFields\Enums\CustomFieldGeneralSettingsField;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CustomFieldGeneralSettingsField::class)]
final class CustomFieldGeneralSettingsFieldTest extends TestCase
{
    /**
     * @return iterable<string, array{CustomFieldGeneralSettingsField, bool}>
     */
    public static function clearableCases(): iterable
    {
        yield 'tooltip' => [CustomFieldGeneralSettingsField::Tooltip, true];
        yield 'select type' => [CustomFieldGeneralSettingsField::SelectType, true];
        yield 'suggest common data' => [CustomFieldGeneralSettingsField::SuggestCommonData, true];
        yield 'validation rule' => [CustomFieldGeneralSettingsField::ValidationRule, true];
        yield 'admin only' => [CustomFieldGeneralSettingsField::AdminOnly, false];
    }

    #[Test]
    #[DataProvider('clearableCases')]
    public function every_setting_except_admin_only_can_be_cleared(
        CustomFieldGeneralSettingsField $field,
        bool $expected,
    ): void {
        self::assertSame($expected, $field->isClearable());
    }
}
