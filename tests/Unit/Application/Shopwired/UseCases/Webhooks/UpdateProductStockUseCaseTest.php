<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Shopwired\UseCases\Webhooks;

use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Contracts\Shopwired\ShopwiredSyncDispatcherInterface;
use App\Application\Contracts\Shopwired\WebhookIdempotencyServiceInterface;
use App\Application\Shopwired\DTOs\StockChangeDataDTO;
use App\Application\Shopwired\DTOs\WebhookContextDTO;
use App\Application\Shopwired\Enums\WebhookTopic;
use App\Application\Shopwired\UseCases\Webhooks\UpdateProductStockUseCase;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;
use Mockery;
use Mockery\Matcher\Closure as ClosureMatcher;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

#[CoversClass(UpdateProductStockUseCase::class)]
final class UpdateProductStockUseCaseTest extends TestCase
{
    private const int PRODUCT_ID = 42;

    private const int WEBHOOK_ID = 7;

    private const int STALENESS_HOURS = 24;

    private ProductRepositoryInterface&MockInterface $products;

    private ShopwiredSyncDispatcherInterface&MockInterface $dispatcher;

    private WebhookIdempotencyServiceInterface&MockInterface $idempotency;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->products = Mockery::mock(ProductRepositoryInterface::class);
        $this->dispatcher = Mockery::mock(ShopwiredSyncDispatcherInterface::class);
        $this->idempotency = Mockery::mock(WebhookIdempotencyServiceInterface::class);
    }

    #[Test]
    #[TestWith([true])]
    #[TestWith([false])]
    public function a_fresh_webhook_writes_the_stock_then_records_it_and_queues_a_sync(bool $isVariation): void
    {
        $eventTime = new DateTimeImmutable('-23 hours');
        $this->idempotency->expects('isSuperseded')
            ->with(self::productId(), WebhookTopic::ProductStockChanged, self::WEBHOOK_ID)
            ->andReturnFalse();
        $this->products->expects('updateStock')
            ->with(Mockery::on(static fn(Sku $sku): bool => $sku->value === 'SKU-A'), $isVariation, 9)
            ->globally()->ordered();
        $this->idempotency->expects('recordProcessed')
            ->with(self::productId(), WebhookTopic::ProductStockChanged, self::WEBHOOK_ID, $eventTime)
            ->globally()->ordered();
        $this->dispatcher->expects('dispatchProductSync')->with(self::productId())->globally()->ordered();

        $this->receive($eventTime, $isVariation);
    }

    #[Test]
    public function a_stale_webhook_changes_no_stock(): void
    {
        $this->products->shouldNotReceive('updateStock');
        $this->expectNothingRecordedOrQueued();

        $this->receive(new DateTimeImmutable('-25 hours'));
    }

    #[Test]
    public function a_superseded_webhook_changes_no_stock(): void
    {
        $this->idempotency->expects('isSuperseded')->andReturnTrue();
        $this->products->shouldNotReceive('updateStock');
        $this->expectNothingRecordedOrQueued();

        $this->receive(new DateTimeImmutable());
    }

    #[Test]
    public function a_sku_not_stored_locally_fails_the_webhook_without_recording_it(): void
    {
        $this->idempotency->expects('isSuperseded')->andReturnFalse();
        $this->products->expects('updateStock')->andThrow(new RecordNotFoundException('product', 'SKU-A'));
        $this->expectNothingRecordedOrQueued();

        $this->expectException(RecordNotFoundException::class);

        $this->receive(new DateTimeImmutable());
    }

    private function expectNothingRecordedOrQueued(): void
    {
        $this->idempotency->shouldNotReceive('recordProcessed');
        $this->dispatcher->shouldNotReceive('dispatchProductSync');
    }

    private function receive(DateTimeImmutable $eventTime, bool $isVariation = false): void
    {
        new UpdateProductStockUseCase(
            $this->products,
            $this->dispatcher,
            $this->idempotency,
            Mockery::mock(LoggerInterface::class)->shouldIgnoreMissing(),
            self::STALENESS_HOURS,
        )->execute(
            new WebhookContextDTO($eventTime, self::WEBHOOK_ID, WebhookTopic::ProductStockChanged),
            new StockChangeDataDTO(IntId::from(self::PRODUCT_ID), Sku::fromTrusted('SKU-A'), $isVariation, 9),
        );
    }

    private static function productId(): ClosureMatcher
    {
        return Mockery::on(static fn(IntId $id): bool => $id->value === self::PRODUCT_ID);
    }
}
