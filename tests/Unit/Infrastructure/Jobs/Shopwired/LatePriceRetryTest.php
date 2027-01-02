<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Jobs\Shopwired;

use App\Application\Contracts\Linnworks\InventoryUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductClientInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Contracts\Shopwired\SaleReconciliationDispatcherInterface;
use App\Application\Contracts\Shopwired\SaleSettingsRepositoryInterface;
use App\Application\Shopwired\PricingUpdate\UseCases\UpdateProductSellingPricesUseCase;
use App\Domain\Catalog\Product\Commands\UpdatePriceCommand;
use App\Domain\Catalog\Product\ValueObjects\EarlierPrices;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Jobs\Shopwired\UpdateSellingPriceBatchJob;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use ReflectionProperty;
use Tests\Advanced\SellingPrices\PriceSaveSystem;
use Tests\Advanced\SellingPrices\ShopPrices;

final class LatePriceRetryTest extends TestCase
{
    #[Test]
    public function a_late_bulk_retry_keeps_the_newer_staff_price(): void
    {
        [$system, $useCase] = self::shopSellingAt900();
        $job = self::bulkChange(10.00);

        $system->shop->startTry(['batches' => [1], 'readBackFails' => false, 'webhookFollows' => false]);
        $failed = false;
        try {
            $job->handle($useCase, new NullLogger());
        } catch (ExternalServiceUnavailableException) {
            $failed = true;
        }
        self::assertTrue($failed, 'first try asks for a retry');
        self::assertSame([900, null], $system->shop->prices->priceAndSale('1000'), 'first try changed nothing');

        $system->shop->startTry(null);
        $useCase->execute([self::price(12.00)]);
        self::assertSame([1200, null], $system->shop->prices->priceAndSale('1000'), 'staff save landed');

        $job->handle($useCase, new NullLogger());
        self::assertSame([1200, null], $system->shop->prices->priceAndSale('1000'), 'the newer price survives the retry');
    }

    #[Test]
    public function a_sku_skipped_for_a_newer_price_is_named_in_a_warning(): void
    {
        [$system, $useCase] = self::shopSellingAt900();
        $system->shop->startTry(null);
        $useCase->execute([self::price(12.00)]);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')->with(
            'Bulk selling price update: SKU skipped, a newer price was saved after this change was queued',
            ['product_id' => ShopPrices::PRODUCT_ID, 'sku' => '1000'],
        );

        self::bulkChange(10.00)->handle($useCase, $logger);
    }

    #[Test]
    public function a_bulk_change_with_no_newer_price_is_saved_without_a_warning(): void
    {
        [$system, $useCase] = self::shopSellingAt900();
        $system->shop->startTry(null);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('warning');

        $job = self::bulkChange(10.00);
        $job->handle($useCase, $logger);
        $job->handle($useCase, $logger);

        self::assertSame([1000, null], $system->shop->prices->priceAndSale('1000'));
    }

    /**
     * @return array{PriceSaveSystem, UpdateProductSellingPricesUseCase}
     */
    private static function shopSellingAt900(): array
    {
        $system = new PriceSaveSystem(
            new ShopPrices([['price' => 900, 'sale' => null]]),
            self::createStub(ProductClientInterface::class),
            self::createStub(InventoryUpdateClientInterface::class),
            self::createStub(ProductRepositoryInterface::class),
            self::createStub(SaleSettingsRepositoryInterface::class),
            self::createStub(SaleReconciliationDispatcherInterface::class),
        );

        return [$system, (new ReflectionProperty($system, 'useCase'))->getValue($system)];
    }

    private static function bulkChange(float $gross): UpdateSellingPriceBatchJob
    {
        return new UpdateSellingPriceBatchJob(
            IntId::from(ShopPrices::PRODUCT_ID),
            [self::price($gross)],
            new EarlierPrices(['1000' => Money::inclusive(9.00)]),
        );
    }

    private static function price(float $gross): UpdatePriceCommand
    {
        return new UpdatePriceCommand(Sku::fromString('1000'), price: Money::inclusive($gross));
    }
}
