<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Catalog\Order\ValueObjects;

use App\Domain\Catalog\Order\ValueObjects\OrderShipping;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(OrderShipping::class)]
final class OrderShippingTest extends TestCase
{
    /**
     * @param array<string, mixed> $overrides
     */
    private function createOrderShipping(array $overrides = []): OrderShipping
    {
        $defaults = [
            'id' => 42,
            'name' => 'Standard Delivery',
            'chargeNet' => 5.99,
            'vatRatePercent' => 20.0,
        ];

        $data = \array_merge($defaults, $overrides);

        return new OrderShipping(...$data);
    }

    #[Test]
    public function it_creates_order_shipping_with_valid_data(): void
    {
        $shipping = $this->createOrderShipping();

        $this->assertSame('Standard Delivery', $shipping->name);
        $this->assertSame(5.99, $shipping->chargeNet);
        $this->assertSame(20.0, $shipping->vatRatePercent);
    }

    #[Test]
    public function it_accepts_a_null_name_for_staff_orders_without_a_shipping_method(): void
    {
        $shipping = $this->createOrderShipping(['name' => null]);

        $this->assertNull($shipping->name);
    }

    #[Test]
    public function it_throws_if_charge_is_negative(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Shipping charge cannot be negative');

        $this->createOrderShipping(['chargeNet' => -0.01]);
    }

    #[Test]
    public function it_accepts_zero_charge(): void
    {
        $shipping = $this->createOrderShipping(['chargeNet' => 0.0]);

        $this->assertSame(0.0, $shipping->chargeNet);
    }

    #[Test]
    public function it_accepts_positive_charge(): void
    {
        $shipping = $this->createOrderShipping(['chargeNet' => 15.99]);

        $this->assertSame(15.99, $shipping->chargeNet);
    }

    #[Test]
    public function it_throws_if_vat_rate_is_negative(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('VAT rate cannot be negative');

        $this->createOrderShipping(['vatRatePercent' => -0.01]);
    }

    #[Test]
    public function it_accepts_zero_vat_rate(): void
    {
        $shipping = $this->createOrderShipping(['vatRatePercent' => 0.0]);

        $this->assertSame(0.0, $shipping->vatRatePercent);
    }

    #[Test]
    public function it_accepts_positive_vat_rate(): void
    {
        $shipping = $this->createOrderShipping(['vatRatePercent' => 20.0]);

        $this->assertSame(20.0, $shipping->vatRatePercent);
    }
}
