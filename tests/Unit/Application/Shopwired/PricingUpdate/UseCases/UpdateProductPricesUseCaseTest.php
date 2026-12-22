<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Shopwired\PricingUpdate\UseCases;

use App\Application\Catalog\RetailPricing\UseCases\UpdateProductRetailPricesUseCase;
use App\Application\Shopwired\PricingUpdate\Results\FailedPriceUpdateResult;
use App\Application\Shopwired\PricingUpdate\Results\PriceUpdateResult;
use App\Application\Shopwired\PricingUpdate\UseCases\UpdateProductPricesUseCase;
use App\Application\Shopwired\PricingUpdate\UseCases\UpdateProductSellingPricesUseCase;
use App\Domain\Catalog\Product\Commands\UpdatePriceCommand;
use App\Domain\Catalog\Product\Commands\UpdateRetailPriceCommand;
use App\Domain\Catalog\Product\ValueObjects\SaleSettings;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\ValueObjects\IntId;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

#[CoversClass(UpdateProductPricesUseCase::class)]
#[Group('bypass-finals')]
final class UpdateProductPricesUseCaseTest extends TestCase
{
    private const int PRODUCT_ID = 501;

    private UpdateProductSellingPricesUseCase&MockInterface $sellingPrices;

    private UpdateProductRetailPricesUseCase&MockInterface $retailPrices;

    private LoggerInterface&MockInterface $logger;

    private UpdateProductPricesUseCase $useCase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->sellingPrices = Mockery::mock(UpdateProductSellingPricesUseCase::class);
        $this->retailPrices = Mockery::mock(UpdateProductRetailPricesUseCase::class);
        $this->logger = Mockery::mock(LoggerInterface::class)->shouldIgnoreMissing();

        $this->useCase = new UpdateProductPricesUseCase($this->sellingPrices, $this->retailPrices, $this->logger);
    }

    #[Test]
    public function routes_selling_and_rrp_changes_to_their_own_use_case_and_merges_the_results(): void
    {
        $priceOnly = new UpdatePriceCommand(Sku::fromTrusted('PRICE-ONLY'), price: Money::inclusive(30.00));
        $saleOnly = new UpdatePriceCommand(Sku::fromTrusted('SALE-ONLY'), salePrice: Money::inclusive(25.00));
        $rrpOnly = new UpdatePriceCommand(Sku::fromTrusted('RRP-ONLY'), rrp: Money::inclusive(40.00));
        $priceAndRrp = new UpdatePriceCommand(
            Sku::fromTrusted('BOTH'),
            price: Money::inclusive(50.00),
            rrp: Money::inclusive(60.00),
        );
        $saleSettings = new SaleSettings(saleReason: 'Clearance');
        $failure = new FailedPriceUpdateResult(Sku::fromTrusted('SALE-ONLY'), 'rejected');

        $this->sellingPrices->expects('execute')
            ->with([$priceOnly, $saleOnly, $priceAndRrp], $saleSettings)
            ->andReturn(new PriceUpdateResult(total: 3, succeeded: 2, permanentFailures: [$failure]));
        $this->retailPrices->expects('execute')
            ->with(
                Mockery::on(static fn(IntId $id): bool => $id->value === self::PRODUCT_ID),
                Mockery::on(static fn(array $commands): bool => self::rrpPairs($commands) === [
                    ['RRP-ONLY', 40.00],
                    ['BOTH', 60.00],
                ]),
            )
            ->andReturn(new PriceUpdateResult(total: 2, succeeded: 2));

        $result = $this->useCase->execute(
            IntId::from(self::PRODUCT_ID),
            [$priceOnly, $saleOnly, $rrpOnly, $priceAndRrp],
            $saleSettings,
        );

        self::assertSame(4, $result->total);
        self::assertSame(4, $result->succeeded);
        self::assertSame([$failure], $result->permanentFailures);
        self::assertSame([], $result->temporaryFailures);
    }

    #[Test]
    public function rrp_only_updates_never_reach_the_selling_price_use_case(): void
    {
        $command = new UpdatePriceCommand(Sku::fromTrusted('RRP-ONLY'), rrp: Money::inclusive(40.00));

        $this->sellingPrices->shouldNotReceive('execute');
        $this->retailPrices->expects('execute')->andReturn(new PriceUpdateResult(total: 1, succeeded: 1));

        $result = $this->useCase->execute(IntId::from(self::PRODUCT_ID), [$command]);

        self::assertSame(1, $result->total);
        self::assertSame(1, $result->succeeded);
        self::assertTrue($result->allSucceeded());
    }

    #[Test]
    public function selling_only_updates_never_reach_the_retail_price_use_case(): void
    {
        $command = new UpdatePriceCommand(Sku::fromTrusted('PRICE-ONLY'), price: Money::inclusive(30.00));

        $this->sellingPrices->expects('execute')->with([$command], null)
            ->andReturn(new PriceUpdateResult(total: 1, succeeded: 1));
        $this->retailPrices->shouldNotReceive('execute');

        $result = $this->useCase->execute(IntId::from(self::PRODUCT_ID), [$command]);

        self::assertSame(1, $result->total);
        self::assertSame(1, $result->succeeded);
    }

    #[Test]
    public function an_empty_update_calls_neither_use_case_and_reports_nothing_done(): void
    {
        $this->sellingPrices->shouldNotReceive('execute');
        $this->retailPrices->shouldNotReceive('execute');

        $result = $this->useCase->execute(IntId::from(self::PRODUCT_ID), []);

        self::assertSame(0, $result->total);
        self::assertSame(0, $result->succeeded);
        self::assertFalse($result->hasFailures());
    }

    #[Test]
    public function a_failed_rrp_upsert_marks_every_rrp_sku_failed_and_keeps_the_selling_result(): void
    {
        $priceAndRrp = new UpdatePriceCommand(
            Sku::fromTrusted('BOTH'),
            price: Money::inclusive(50.00),
            rrp: Money::inclusive(60.00),
        );
        $rrpOnly = new UpdatePriceCommand(Sku::fromTrusted('RRP-ONLY'), rrp: Money::inclusive(40.00));
        $exception = new DatabaseOperationFailedException('upsert retail prices', 'connection lost');

        $this->sellingPrices->expects('execute')->andReturn(new PriceUpdateResult(total: 1, succeeded: 1));
        $this->retailPrices->expects('execute')->andThrow($exception);
        $this->logger->expects('error')->with('Retail price bulk upsert failed', [
            'product_id' => self::PRODUCT_ID,
            'rrp_commands' => 2,
            'exception' => $exception->getMessage(),
        ]);

        $result = $this->useCase->execute(IntId::from(self::PRODUCT_ID), [$priceAndRrp, $rrpOnly]);

        self::assertSame(2, $result->total);
        self::assertSame(1, $result->succeeded);
        self::assertSame(
            [['BOTH', $exception->getMessage()], ['RRP-ONLY', $exception->getMessage()]],
            \array_map(
                static fn(FailedPriceUpdateResult $failure): array => [$failure->sku?->value, $failure->error],
                $result->permanentFailures,
            ),
        );
        self::assertTrue($result->isPartialSuccess());
    }

    #[Test]
    public function an_unavailable_retail_store_is_reported_as_failures_not_thrown(): void
    {
        $rrpOnly = new UpdatePriceCommand(Sku::fromTrusted('RRP-ONLY'), rrp: Money::inclusive(40.00));

        $this->sellingPrices->shouldNotReceive('execute');
        $this->retailPrices->expects('execute')->andThrow(new ExternalServiceUnavailableException('Supabase'));

        $result = $this->useCase->execute(IntId::from(self::PRODUCT_ID), [$rrpOnly]);

        self::assertSame(1, $result->total);
        self::assertSame(0, $result->succeeded);
        self::assertCount(1, $result->permanentFailures);
        self::assertSame('RRP-ONLY', $result->permanentFailures[0]->sku?->value);
    }

    /**
     * @param array<array-key, mixed> $commands
     *
     * @return list<array{string, float}>
     */
    private static function rrpPairs(array $commands): array
    {
        return \array_values(\array_map(
            static fn(UpdateRetailPriceCommand $command): array => [$command->sku->value, $command->rrp->toGross()],
            $commands,
        ));
    }
}
