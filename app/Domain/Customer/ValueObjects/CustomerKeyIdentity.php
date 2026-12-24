<?php

declare(strict_types=1);

namespace App\Domain\Customer\ValueObjects;

final readonly class CustomerKeyIdentity
{
    private const string EMAIL_KIND = 'email';

    private const string ADDRESS_KIND = 'address';

    public function __construct(
        private ?string $billingEmail,
        private ?string $deliveryEmail,
        private ?string $deliveryPostcode,
        private ?string $deliveryName,
        private ?string $deliveryCompany,
    ) {}

    /**
     * @return string|null null when the order holds no detail that identifies a customer
     */
    public function text(): ?string
    {
        $email = self::firstFilled(self::normalise($this->billingEmail), self::normalise($this->deliveryEmail));

        return $email !== null ? self::EMAIL_KIND . ':' . $email : $this->addressText();
    }

    private function addressText(): ?string
    {
        $postcode = \str_replace(' ', '', self::normalise($this->deliveryPostcode));
        $name = self::firstFilled(self::normalise($this->deliveryCompany), self::normalise($this->deliveryName));

        return $postcode !== '' && $name !== null ? self::ADDRESS_KIND . ':' . $postcode . ':' . $name : null;
    }

    private static function firstFilled(string $preferred, string $fallback): ?string
    {
        return \array_find([$preferred, $fallback], static fn(string $value): bool => $value !== '');
    }

    private static function normalise(?string $value): string
    {
        return \mb_strtolower(\mb_trim((string) \preg_replace('/\s+/u', ' ', $value ?? '')));
    }
}
