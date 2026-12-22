<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Shopwired\Factories;

use App\Application\Contracts\Catalog\CustomFieldRepositoryInterface;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldItemType;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldType;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Catalog\CustomFields\ValueObjects\ConfiguredFieldDefinition;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldDefinition;
use App\Domain\Catalog\CustomFields\ValueObjects\DateTimeCustomFieldValue;
use App\Domain\Catalog\CustomFields\ValueObjects\StringCustomFieldValue;
use App\Domain\Catalog\Product\Enums\SaleCustomField;
use App\Domain\Catalog\Product\ValueObjects\SaleSettings;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Shopwired\Factories\CustomFieldValueFactory;
use DateTimeImmutable;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
final class CustomFieldValueFactoryTest extends TestCase
{
    private CustomFieldRepositoryInterface&MockInterface $repository;

    private CustomFieldValueFactory $factory;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = Mockery::mock(CustomFieldRepositoryInterface::class);
        $this->factory = new CustomFieldValueFactory($this->repository, CustomFieldItemType::Product);
    }

    #[Test]
    public function from_raw_fields_accepts_valid_choice_value(): void
    {
        $this->stubRegistryWith([
            $this->createChoiceDefinition('color', ['Red', 'Green', 'Blue']),
        ]);

        $result = $this->factory->fromRawFields(['color' => 'Red']);

        self::assertCount(1, $result);
        self::assertInstanceOf(StringCustomFieldValue::class, $result->toList()[0]);
        self::assertSame('Red', $result->toList()[0]->rawValue());
    }

    #[Test]
    public function from_raw_fields_throws_on_invalid_choice_value(): void
    {
        $this->stubRegistryWith([
            $this->createChoiceDefinition('color', ['Red', 'Green', 'Blue']),
        ]);

        try {
            $this->factory->fromRawFields(['color' => 'Yellow']);
            self::fail('Expected InvalidCustomFieldValueException');
        } catch (InvalidCustomFieldValueException $e) {
            self::assertSame('color', $e->fieldName);
            self::assertSame(CustomFieldType::Choice, $e->expectedType);
            self::assertSame('string (invalid choice)', $e->actualType);
            self::assertSame('Yellow', $e->rawValue);
        }
    }

    #[Test]
    public function from_raw_fields_throws_on_invalid_list_value(): void
    {
        $this->stubRegistryWith([
            $this->createListDefinition('size', ['Small', 'Medium', 'Large']),
        ]);

        $this->expectException(InvalidCustomFieldValueException::class);

        $this->factory->fromRawFields(['size' => 'Extra Large']);
    }

    #[Test]
    public function from_raw_fields_skips_choice_check_for_non_string_values(): void
    {
        $this->stubRegistryWith([
            $this->createChoiceDefinition('color', ['Red', 'Green', 'Blue']),
        ]);

        $this->expectException(InvalidCustomFieldValueException::class);

        $this->factory->fromRawFields(['color' => 123]);
    }

    #[Test]
    public function from_raw_fields_accepts_date_string_for_date_field(): void
    {
        $this->stubRegistryWith([
            $this->createDateDefinition('preorder_date'),
        ]);

        $result = $this->factory->fromRawFields(['preorder_date' => '2026-06-15']);

        self::assertCount(1, $result);
        self::assertInstanceOf(DateTimeCustomFieldValue::class, $result->toList()[0]);
        self::assertSame('2026-06-15', $result->toList()[0]->rawValue()->format('Y-m-d'));
    }

    #[Test]
    public function from_raw_fields_accepts_integer_timestamp_for_date_field(): void
    {
        $this->stubRegistryWith([
            $this->createDateDefinition('preorder_date'),
        ]);

        $result = $this->factory->fromRawFields(['preorder_date' => 1718409600]);

        self::assertCount(1, $result);
        self::assertInstanceOf(DateTimeCustomFieldValue::class, $result->toList()[0]);
    }

    #[Test]
    public function reads_written_sale_end_date_back_as_full_date(): void
    {
        $this->stubRegistryWith([
            $this->createDateDefinition(SaleCustomField::DateEnd->value),
        ]);
        $written = SaleSettings::toCustomFieldsArray(
            new SaleSettings(saleReason: 'Summer sale', saleEndDate: new DateTimeImmutable('2026-07-31')),
            new DateTimeImmutable('2026-07-01'),
        )[SaleCustomField::DateEnd->value];

        $result = $this->factory->fromRawFields([SaleCustomField::DateEnd->value => $written]);

        $value = $result->toList()[0];
        self::assertInstanceOf(DateTimeCustomFieldValue::class, $value);
        self::assertSame('2026-07-31 00:00:00 Europe/London', $value->value->format('Y-m-d H:i:s e'));
    }

    #[Test]
    public function from_raw_fields_throws_on_boolean_for_date_field(): void
    {
        $this->stubRegistryWith([
            $this->createDateDefinition('preorder_date'),
        ]);

        $this->expectException(InvalidCustomFieldValueException::class);

        $this->factory->fromRawFields(['preorder_date' => true]);
    }

    #[Test]
    public function from_raw_fields_accepts_null_value_to_clear_field(): void
    {
        $this->stubRegistryWith([
            $this->createListDefinition('size', ['Small', 'Medium', 'Large']),
        ]);

        $result = $this->factory->fromRawFields(['size' => null]);

        self::assertSame([], $result->toList());
    }

    #[Test]
    public function from_raw_fields_mixes_null_and_typed_values(): void
    {
        $this->stubRegistryWith([
            $this->createChoiceDefinition('color', ['Red', 'Green', 'Blue']),
            $this->createListDefinition('size', ['Small', 'Medium', 'Large']),
        ]);

        $result = $this->factory->fromRawFields(['color' => 'Red', 'size' => null]);

        self::assertCount(1, $result);
        self::assertSame('Red', $result->toList()[0]->rawValue());
    }

    /**
     * @param list<ConfiguredFieldDefinition> $definitions
     */
    private function stubRegistryWith(array $definitions): void
    {
        $this->repository
            ->shouldReceive('findAll')
            ->once()
            ->andReturn($definitions);
    }

    /**
     * @param list<string> $allowedValues
     */
    private function createChoiceDefinition(string $name, array $allowedValues): ConfiguredFieldDefinition
    {
        return self::wrap(new CustomFieldDefinition(
            shopwiredId: 1,
            name: $name,
            type: CustomFieldType::Choice,
            label: \ucfirst($name),
            itemType: CustomFieldItemType::Product,
            sortOrder: 0,
            allowedValues: $allowedValues,
        ));
    }

    /**
     * @param list<string> $allowedValues
     */
    private function createListDefinition(string $name, array $allowedValues): ConfiguredFieldDefinition
    {
        return self::wrap(new CustomFieldDefinition(
            shopwiredId: 2,
            name: $name,
            type: CustomFieldType::List,
            label: \ucfirst($name),
            itemType: CustomFieldItemType::Product,
            sortOrder: 1,
            allowedValues: $allowedValues,
        ));
    }

    private function createDateDefinition(string $name): ConfiguredFieldDefinition
    {
        return self::wrap(new CustomFieldDefinition(
            shopwiredId: 3,
            name: $name,
            type: CustomFieldType::Date,
            label: \ucfirst($name),
            itemType: CustomFieldItemType::Product,
            sortOrder: 0,
            allowedValues: null,
        ));
    }

    #[Test]
    public function typed_value_rejects_a_value_list_with_a_non_string_element(): void
    {
        $this->expectException(InvalidCustomFieldValueException::class);

        CustomFieldValueFactory::createTypedValueFromDefinition(
            self::wrapType('related_tags', CustomFieldType::ValueList),
            ['valid', 123],
        );
    }

    #[Test]
    public function typed_value_rejects_a_product_list_with_a_non_integer_element(): void
    {
        $this->expectException(InvalidCustomFieldValueException::class);

        CustomFieldValueFactory::createTypedValueFromDefinition(
            self::wrapType('related_pins', CustomFieldType::ProductList),
            [1, 'two'],
        );
    }

    private static function wrapType(string $name, CustomFieldType $type): ConfiguredFieldDefinition
    {
        return self::wrap(new CustomFieldDefinition(
            shopwiredId: 4,
            name: $name,
            type: $type,
            label: null,
            itemType: CustomFieldItemType::Product,
            sortOrder: 0,
            allowedValues: null,
        ));
    }

    private static function wrap(CustomFieldDefinition $base): ConfiguredFieldDefinition
    {
        return new ConfiguredFieldDefinition(
            new Uuid('11111111-2222-3333-4444-555555555555'),
            $base,
            null,
            null,
        );
    }
}
