<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Catalog\CustomFields\Enums;

use App\Domain\Catalog\CustomFields\Enums\CustomFieldItemType;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldType;
use App\Domain\Catalog\CustomFields\Enums\FieldAccess;
use App\Domain\Catalog\CustomFields\ValueObjects\ConfiguredFieldDefinition;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldDefinition;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldGeneralSettings;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\CustomFields\ValueObjects\StringCustomFieldValue;
use App\Domain\ValueObjects\Uuid;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(FieldAccess::class)]
#[CoversClass(ConfiguredFieldDefinition::class)]
#[CoversClass(CustomFieldValueList::class)]
final class FieldAccessTest extends TestCase
{
    /**
     * @return iterable<string, array{string|null, FieldAccess}>
     */
    public static function roleProvider(): iterable
    {
        yield 'admin' => ['admin', FieldAccess::Unrestricted];
        yield 'manager' => ['manager', FieldAccess::Unrestricted];
        yield 'standard' => ['standard', FieldAccess::ExcludeAdminOnly];
        yield 'guest' => ['guest', FieldAccess::ExcludeAdminOnly];
        yield 'unknown role' => ['owner', FieldAccess::ExcludeAdminOnly];
        yield 'no role' => [null, FieldAccess::ExcludeAdminOnly];
    }

    #[Test]
    #[DataProvider('roleProvider')]
    public function for_role_name_grants_unrestricted_access_to_the_admin_area_tier_only(?string $roleName, FieldAccess $expected): void
    {
        self::assertSame($expected, FieldAccess::forRoleName($roleName));
    }

    #[Test]
    public function exclude_admin_only_rejects_only_definitions_flagged_admin_only(): void
    {
        self::assertFalse(FieldAccess::ExcludeAdminOnly->allows(self::definition('secret', adminOnly: true)));
        self::assertTrue(FieldAccess::ExcludeAdminOnly->allows(self::definition('note', adminOnly: false)));
        self::assertTrue(FieldAccess::ExcludeAdminOnly->allows(self::definition('bare', adminOnly: null)));
    }

    #[Test]
    public function unrestricted_allows_admin_only_definitions(): void
    {
        self::assertTrue(FieldAccess::Unrestricted->allows(self::definition('secret', adminOnly: true)));
    }

    #[Test]
    public function a_definition_without_general_settings_is_not_admin_only(): void
    {
        self::assertFalse(self::definition('bare', adminOnly: null)->isAdminOnly());
        self::assertTrue(self::definition('secret', adminOnly: true)->isAdminOnly());
    }

    #[Test]
    public function visible_to_drops_admin_only_fields_and_keeps_order(): void
    {
        $first = new StringCustomFieldValue(self::definition('first', adminOnly: false), 'a');
        $secret = new StringCustomFieldValue(self::definition('secret', adminOnly: true), 'b');
        $last = new StringCustomFieldValue(self::definition('last', adminOnly: null), 'c');
        $list = CustomFieldValueList::from([$first, $secret, $last]);

        self::assertSame([$first, $last], $list->visibleTo(FieldAccess::ExcludeAdminOnly)->toList());
        self::assertSame([$first, $secret, $last], $list->visibleTo(FieldAccess::Unrestricted)->toList());
    }

    private static function definition(string $name, ?bool $adminOnly): ConfiguredFieldDefinition
    {
        return new ConfiguredFieldDefinition(
            internalId: new Uuid('11111111-2222-3333-4444-555555555555'),
            base: new CustomFieldDefinition(
                shopwiredId: 1,
                name: $name,
                type: CustomFieldType::Text,
                label: null,
                itemType: CustomFieldItemType::Product,
                sortOrder: null,
                allowedValues: null,
            ),
            generalSettings: $adminOnly === null ? null : new CustomFieldGeneralSettings(
                tooltip: null,
                selectType: null,
                suggestCommonData: null,
                adminOnly: $adminOnly,
                validationRule: null,
            ),
            productSettings: null,
        );
    }
}
