<?php

declare(strict_types=1);

namespace App\Domain\OrderRefund\ValueObjects;

use Webmozart\Assert\Assert;

/**
 * The comment that ties a ShopWired refund to its Linnworks refund. ShopWired returns it as the refund's name.
 */
final readonly class RefundTag
{
    private const string PREFIX = 'Linnworks refund ';

    private const string PATTERN = '/(?<!\w)Linnworks refund (\d{1,10})(?!\d)/i';

    public function __construct(
        public int $linnworksRefundId,
    ) {
        Assert::greaterThan($linnworksRefundId, 0, 'A Linnworks refund ID must be positive');
    }

    public static function fromRefundName(string $name): ?self
    {
        $matches = [];

        return \preg_match(self::PATTERN, $name, $matches) === 1 && (int) $matches[1] > 0
            ? new self((int) $matches[1])
            : null;
    }

    public function comment(): string
    {
        return self::PREFIX . $this->linnworksRefundId;
    }

    public function isOn(string $refundName): bool
    {
        return self::fromRefundName($refundName)?->linnworksRefundId === $this->linnworksRefundId;
    }
}
