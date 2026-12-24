<?php

declare(strict_types=1);

namespace Tests\Advanced\OrderSync;

use App\Application\QuickBooks\OrderSync\DTOs\SourceOrderRowDTO;
use App\Application\QuickBooks\OrderSync\DTOs\SourceOrderRowLineDTO;
use App\Domain\Catalog\Order\ValueObjects\OrderLifecycleStatus;
use App\Domain\Catalog\Order\ValueObjects\RawPaymentMethod;
use DateTimeImmutable;
use Tests\Unit\Application\QuickBooks\OrderSync\SyncOrderFixture;

/**
 * Two ShopWired orders: one paid by card, which becomes a sales receipt, and one on account, which becomes an invoice.
 */
final class SourceOrders
{
    public const int PAID = 1001;

    public const int ON_ACCOUNT = 1002;

    public const array REFERENCES = [self::PAID, self::ON_ACCOUNT];

    /** @var array<int, true> */
    private array $cancelled = [];

    public static function skuOf(int $reference): string
    {
        return "SKU-{$reference}";
    }

    public function cancel(int $reference): void
    {
        $this->cancelled[$reference] = true;
    }

    /**
     * @return list<int>
     */
    public function notCancelled(): array
    {
        return \array_values(\array_filter(self::REFERENCES, fn(int $reference): bool => ! isset($this->cancelled[$reference])));
    }

    /**
     * @param list<int> $references
     *
     * @return array<int, SourceOrderRowDTO>
     */
    public function rows(array $references): array
    {
        $rows = [];
        foreach ($references as $reference) {
            $rows[$reference] = $this->row($reference);
        }

        return $rows;
    }

    private function row(int $reference): SourceOrderRowDTO
    {
        $paymentMethod = $reference === self::PAID ? RawPaymentMethod::OpayoHosted : RawPaymentMethod::Credit;

        return new SourceOrderRowDTO(
            reference: $reference,
            externalId: $reference + 5000,
            createdAt: new DateTimeImmutable('2026-11-02 14:30:00'),
            status: isset($this->cancelled[$reference]) ? OrderLifecycleStatus::Cancelled : OrderLifecycleStatus::Processing,
            paymentMethod: $paymentMethod->value,
            billing: SyncOrderFixture::contact(),
            billingEmail: 'buyer@example.test',
            billingPhone: '01234 567890',
            delivery: SyncOrderFixture::contact(),
            shippingMethod: 'Next Day Delivery',
            shippingTotalNet: '0.000000',
            shippingVatRate: '20',
            comments: '',
            transactionId: '',
            lines: [new SourceOrderRowLineDTO(self::skuOf($reference), 'Easy Grip Cutlery', 1, '8.333333', '1.666667', '20')],
        );
    }
}
