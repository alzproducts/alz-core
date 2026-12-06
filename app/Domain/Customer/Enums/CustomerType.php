<?php

declare(strict_types=1);

namespace App\Domain\Customer\Enums;

use App\Domain\Exceptions\Data\InvalidEnumValueException;

enum CustomerType: string
{
    case Personal = 'personal';
    case Nhs = 'nhs';
    case Government = 'government';
    case CareHome = 'care_home';
    case Charity = 'charity';
    case OtherBusiness = 'other_business';

    public function label(): string
    {
        return match ($this) {
            self::Personal => 'Personal',
            self::Nhs => 'NHS',
            self::Government => 'Government',
            self::CareHome => 'Care Home',
            self::Charity => 'Charity',
            self::OtherBusiness => 'Other Business',
        };
    }

    public function isBusinessCustomer(): bool
    {
        return match ($this) {
            self::Nhs,
            self::Government,
            self::CareHome,
            self::Charity,
            self::OtherBusiness => true,
            self::Personal => false,
        };
    }

    /**
     * @throws InvalidEnumValueException
     */
    public static function fromValue(string $value): self
    {
        return self::tryFrom($value)
            ?? throw InvalidEnumValueException::invalidBackingValue(self::class, $value);
    }
}
