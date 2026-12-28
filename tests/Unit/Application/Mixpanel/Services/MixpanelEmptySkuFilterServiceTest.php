<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Mixpanel\Services;

use App\Application\Contracts\ErrorReporterInterface;
use App\Application\Mixpanel\Services\MixpanelEmptySkuFilterService;
use App\Domain\Catalog\Order\Enums\PreOrderStatus;
use App\Domain\Catalog\Order\ValueObjects\Order;
use App\Domain\Catalog\Order\ValueObjects\OrderAddress;
use App\Domain\Catalog\Order\ValueObjects\OrderCustomer;
use App\Domain\Catalog\Order\ValueObjects\OrderProduct;
use App\Domain\Catalog\Order\ValueObjects\OrderStatus;
use App\Domain\Catalog\Order\ValueObjects\OrderStatusType;
use App\Domain\Catalog\Order\ValueObjects\PaymentMethod;
use App\Domain\Exceptions\Data\MissingRequiredDataException;
use DateTimeImmutable;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(MixpanelEmptySkuFilterService::class)]
final class MixpanelEmptySkuFilterServiceTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    private MockInterface&LoggerInterface $logger;

    private MockInterface&ErrorReporterInterface $errorReporter;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->logger = Mockery::mock(LoggerInterface::class);
        $this->errorReporter = Mockery::mock(ErrorReporterInterface::class);
    }

    #[Test]
    public function it_passes_orders_whose_products_all_have_skus_without_reporting(): void
    {
        $this->logger->shouldNotReceive('warning');
        $this->errorReporter->shouldNotReceive('report');
        $orders = [self::order(101, [self::product(1, 'SKU-1')]), self::order(102, [])];

        self::assertSame($orders, $this->filter()->passing($orders));
    }

    #[Test]
    public function it_skips_and_reports_an_order_with_empty_sku_products(): void
    {
        $context = ['order_id' => 202, 'order_reference' => 202, 'empty_sku_product_ids' => [2, 3]];
        $this->logger->shouldReceive('warning')->once()
            ->with('Skipping order with empty-SKU products from Mixpanel sync', $context);
        $this->errorReporter->shouldReceive('report')->once()
            ->withArgs(static fn(MissingRequiredDataException $e, array $reported): bool
                => $reported === $context
                    && $e->dataType === 'product SKU'
                    && $e->operation === 'Mixpanel order sync'
                    && $e->resolution === 'Order #202 has 2 product(s) with empty SKU — apply overrides via order_product_extra_data');
        $valid = self::order(201, [self::product(1, 'SKU-1')]);
        $invalid = self::order(202, [self::product(1, 'SKU-1'), self::product(2, ''), self::product(3, '')]);

        self::assertSame([$valid], $this->filter()->passing([$valid, $invalid]));
    }

    #[Test]
    public function it_skips_an_order_line_with_no_product_id_without_reporting(): void
    {
        $this->logger->shouldNotReceive('warning');
        $this->errorReporter->shouldNotReceive('report');
        $this->logger->shouldReceive('info')->once()
            ->with('Skipping order with a line that has no product ID from Mixpanel sync', ['order_id' => 401]);
        $this->logger->shouldReceive('info')->once()
            ->with('Skipping order with a line that has no product ID from Mixpanel sync', ['order_id' => 402]);

        self::assertSame([], $this->filter()->passing([
            self::order(401, [self::product(1, 'SKU-1'), self::product(null, '')]),
            self::order(402, [self::product(null, 'VOUCHER')]),
        ]));
    }

    #[Test]
    public function it_reports_an_empty_sku_beside_a_line_with_no_product_id(): void
    {
        $context = ['order_id' => 501, 'order_reference' => 501, 'empty_sku_product_ids' => [2]];
        $this->logger->shouldNotReceive('info');
        $this->logger->shouldReceive('warning')->once()->with(Mockery::type('string'), $context);
        $this->errorReporter->shouldReceive('report')->once()
            ->with(Mockery::type(MissingRequiredDataException::class), $context);

        self::assertSame([], $this->filter()->passing([
            self::order(501, [self::product(null, ''), self::product(2, '')]),
        ]));
    }

    #[Test]
    public function it_skips_and_reports_an_order_whose_products_were_not_loaded(): void
    {
        $context = ['order_id' => 301, 'order_reference' => 301, 'empty_sku_product_ids' => []];
        $this->logger->shouldReceive('warning')->once()
            ->with('Skipping order with empty-SKU products from Mixpanel sync', $context);
        $this->errorReporter->shouldReceive('report')->once()
            ->withArgs(static fn(MissingRequiredDataException $e, array $reported): bool
                => $reported === $context && \str_starts_with((string) $e->resolution, 'Order #301 has 0 product(s)'));

        self::assertSame([], $this->filter()->passing([self::order(301, null)]));
    }

    private function filter(): MixpanelEmptySkuFilterService
    {
        return new MixpanelEmptySkuFilterService($this->logger, $this->errorReporter);
    }

    /**
     * @param list<OrderProduct>|null $products
     */
    private static function order(int $reference, ?array $products): Order
    {
        return new Order(
            id: $reference,
            reference: $reference,
            orderPlacedAt: new DateTimeImmutable('2026-11-01 10:00:00'),
            totalGross: 54.0,
            subTotalNet: 45.0,
            shippingTotalNet: 0.0,
            originalShippingTotalNet: 0.0,
            paymentMethod: PaymentMethod::Card,
            comments: '',
            marketing: false,
            hasVatRelief: false,
            isArchived: false,
            isAnonymized: false,
            lineItemVatCalculation: false,
            status: new OrderStatus(1, OrderStatusType::Completed, 'paid', 0),
            customer: new OrderCustomer(1, 0, null, []),
            shipping: null,
            billingAddress: self::address(),
            shippingAddress: self::address(),
            preOrderStatus: PreOrderStatus::None,
            products: $products,
        );
    }

    private static function address(): OrderAddress
    {
        return new OrderAddress(
            name: 'Test',
            emailAddress: 'test@example.com',
            telephone: '01234567890',
            companyName: '',
            addressLine1: '123 Test St',
            addressLine2: '',
            addressLine3: null,
            city: 'London',
            province: '',
            state: null,
            postcode: 'SW1A 1AA',
            country: 'UK',
            countryId: 1,
        );
    }

    private static function product(?int $productId, string $sku): OrderProduct
    {
        return new OrderProduct(
            productId: $productId,
            orderExternalId: 1,
            title: 'Product ' . ($productId ?? 'without ID'),
            sku: $sku,
            price: 45.0,
            priceVat: 9.0,
            total: 45.0,
            totalVat: 9.0,
            originalPrice: 45.0,
            costPrice: null,
            quantity: 1,
            vatRate: 20.0,
            comments: '',
            isPreorder: false,
        );
    }
}
