<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Customer\Enums;

use App\Domain\Customer\Enums\CustomerType;
use App\Domain\Exceptions\Data\InvalidEnumValueException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CustomerType::class)]
final class CustomerTypeTest extends TestCase
{
    /**
     * @return iterable<string, array{CustomerType, bool}>
     */
    public static function businessCustomerCases(): iterable
    {
        yield 'personal' => [CustomerType::Personal, false];
        yield 'nhs' => [CustomerType::Nhs, true];
        yield 'government' => [CustomerType::Government, true];
        yield 'care home' => [CustomerType::CareHome, true];
        yield 'charity' => [CustomerType::Charity, true];
        yield 'other business' => [CustomerType::OtherBusiness, true];
    }

    #[Test]
    #[DataProvider('businessCustomerCases')]
    public function it_classifies_every_type_except_personal_as_a_business_customer(
        CustomerType $type,
        bool $expected,
    ): void {
        self::assertSame($expected, $type->isBusinessCustomer());
    }

    #[Test]
    public function from_value_resolves_a_backing_value(): void
    {
        self::assertSame(CustomerType::CareHome, CustomerType::fromValue('care_home'));
    }

    #[Test]
    public function from_value_rejects_an_unknown_value(): void
    {
        $this->expectException(InvalidEnumValueException::class);

        CustomerType::fromValue('Care Home');
    }
}
