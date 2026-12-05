<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Order\ValueObjects;

use Webmozart\Assert\Assert;

final readonly class OrderCustomer
{
    public const int LEGACY_GUEST_ID = 0;

    /**
     * @param array<string, mixed> $deviceInfo
     */
    public function __construct(
        public int $id,
        public int $type,
        public ?string $dateOfBirth,
        public array $deviceInfo = [],
    ) {
        Assert::greaterThanEq($id, self::LEGACY_GUEST_ID, 'Customer ID must be non-negative');
        Assert::range($type, 0, 3, 'Customer type must be between 0 and 3');
    }

    public function ipAddress(): ?string
    {
        $ip = $this->deviceInfo['ipAddress'] ?? null;

        return \is_string($ip) ? $ip : null;
    }

    public function userAgent(): ?string
    {
        $ua = $this->deviceInfo['userAgent'] ?? null;

        return \is_string($ua) ? $ua : null;
    }

    public function awinChannel(): ?string
    {
        $channel = $this->deviceInfo['awinChannel'] ?? null;

        return \is_string($channel) ? $channel : null;
    }
}
