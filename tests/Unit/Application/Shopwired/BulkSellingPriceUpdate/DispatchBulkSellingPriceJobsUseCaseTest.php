<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Shopwired\BulkSellingPriceUpdate;

use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Contracts\Shopwired\SellingPriceUpdateDispatcherInterface;
use App\Application\Shopwired\BulkSellingPriceUpdate\DispatchBulkSellingPriceJobsUseCase;
use App\Domain\Catalog\Product\Commands\UpdatePriceCommand;
use App\Domain\Catalog\Product\ValueObjects\EarlierPrices;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\ValidationFailedException;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\ValueObjects\IntId;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Tests\Advanced\SellingPrices\ShopPrices;
use Tests\TestCase;

#[CoversClass(DispatchBulkSellingPriceJobsUseCase::class)]
final class DispatchBulkSellingPriceJobsUseCaseTest extends TestCase
{
    private ProductRepositoryInterface&MockInterface $productRepo;

    private SellingPriceUpdateDispatcherInterface&MockInterface $dispatcher;

    private LoggerInterface&MockInterface $logger;

    private DispatchBulkSellingPriceJobsUseCase $useCase;

    /** @var array<int, list<string>> */
    private array $dispatched = [];

    private ?EarlierPrices $earlierPrices = null;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->productRepo = Mockery::mock(ProductRepositoryInterface::class);
        $this->productRepo->shouldReceive('getProduct')->andReturn(new ShopPrices([['price' => 900, 'sale' => null]])->product())->byDefault();
        $this->dispatcher = Mockery::mock(SellingPriceUpdateDispatcherInterface::class);
        $this->logger = Mockery::mock(LoggerInterface::class);
        $this->logger->shouldReceive('info')->byDefault();
        $this->dispatched = [];

        $this->dispatcher->shouldReceive('dispatchSellingPriceBatch')
            ->andReturnUsing(function (IntId $productId, array $commands, EarlierPrices $earlierPrices): void {
                $this->earlierPrices = $earlierPrices;
                $this->dispatched[$productId->value] = \array_map(
                    static fn(UpdatePriceCommand $command): string => $command->sku->value,
                    $commands,
                );
            })
            ->byDefault();

        $this->useCase = new DispatchBulkSellingPriceJobsUseCase($this->productRepo, $this->dispatcher, $this->logger);
    }

    #[Test]
    public function groups_commands_by_owning_product_and_dispatches_one_job_per_product(): void
    {
        $this->productRepo->expects('getSkusGroupedByProductId')->andReturn([
            10 => ['MASTER-A', 'VAR-A1', 'VAR-A2'],
            20 => ['MASTER-B'],
            30 => ['MASTER-C'],
        ]);

        $result = $this->useCase->execute([
            self::command('VAR-A1'),
            self::command('MASTER-B'),
            self::command('MASTER-A'),
        ]);

        $this->assertSame([10 => ['VAR-A1', 'MASTER-A'], 20 => ['MASTER-B']], $this->dispatched);
        $this->assertSame(2, $result->productCount);
        $this->assertSame(3, $result->skuCount);
        $this->assertSame(2, $result->jobsDispatched);
    }

    #[Test]
    public function logs_the_sku_count_before_and_the_totals_after_dispatch(): void
    {
        $this->productRepo->expects('getSkusGroupedByProductId')->andReturn([10 => ['A', 'B']]);
        $this->logger->expects('info')->with('Dispatching bulk selling price update jobs', ['sku_count' => 2]);
        $this->logger->expects('info')->with('Bulk selling price update jobs dispatched', [
            'product_count' => 1,
            'sku_count' => 2,
            'jobs_dispatched' => 1,
        ]);

        $this->useCase->execute([self::command('A'), self::command('B')]);
    }

    #[Test]
    public function rejects_the_whole_batch_when_any_sku_is_unknown_and_dispatches_nothing(): void
    {
        $this->productRepo->expects('getSkusGroupedByProductId')->andReturn([10 => ['KNOWN']]);
        $this->dispatcher->shouldNotReceive('dispatchSellingPriceBatch');

        try {
            $this->useCase->execute([self::command('GHOST-1'), self::command('KNOWN'), self::command('GHOST-2')]);
            $this->fail('Expected ValidationFailedException');
        } catch (ValidationFailedException $e) {
            $this->assertSame('CSV contains SKUs that do not resolve to any local product', $e->reason);
            $this->assertSame(['unresolved_skus' => ['GHOST-1', 'GHOST-2']], $e->context);
        }
    }

    #[Test]
    public function sends_the_price_each_sku_has_when_the_change_is_queued(): void
    {
        $this->productRepo->expects('getSkusGroupedByProductId')->andReturn([ShopPrices::PRODUCT_ID => ['1000']]);

        $this->useCase->execute([self::command('1000')]);

        $this->assertFalse($this->earlierPrices?->hasNewerPrice(Sku::fromTrusted('1000'), Money::inclusive(9.00), []));
        $this->assertTrue($this->earlierPrices->hasNewerPrice(Sku::fromTrusted('1000'), Money::inclusive(9.01), []));
    }

    private static function command(string $sku): UpdatePriceCommand
    {
        return new UpdatePriceCommand(Sku::fromTrusted($sku), price: Money::inclusive(25.00));
    }
}
