<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Shopwired\UseCases\Webhooks;

use App\Application\Contracts\Shopwired\OrderRepositoryInterface;
use App\Application\Contracts\Shopwired\ShopwiredSyncDispatcherInterface;
use App\Application\Contracts\Shopwired\WebhookIdempotencyServiceInterface;
use App\Application\Shopwired\DTOs\WebhookContextDTO;
use App\Application\Shopwired\Enums\WebhookTopic;
use App\Application\Shopwired\UseCases\Webhooks\UpdateOrderStatusUseCase;
use App\Domain\Catalog\Order\ValueObjects\OrderStatus;
use App\Domain\Catalog\Order\ValueObjects\OrderStatusType;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;
use Mockery;
use Mockery\Matcher\Closure as ClosureMatcher;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

#[CoversClass(UpdateOrderStatusUseCase::class)]
final class UpdateOrderStatusUseCaseTest extends TestCase
{
    private const int ORDER_ID = 42;

    private const int WEBHOOK_ID = 7;

    private const int STALENESS_HOURS = 24;

    private OrderRepositoryInterface&MockInterface $orders;

    private ShopwiredSyncDispatcherInterface&MockInterface $dispatcher;

    private WebhookIdempotencyServiceInterface&MockInterface $idempotency;

    private OrderStatus $status;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->orders = Mockery::mock(OrderRepositoryInterface::class);
        $this->dispatcher = Mockery::mock(ShopwiredSyncDispatcherInterface::class);
        $this->idempotency = Mockery::mock(WebhookIdempotencyServiceInterface::class);
        $this->status = new OrderStatus(id: 3, name: OrderStatusType::Dispatched, type: 'dispatched', sortOrder: 5);
    }

    #[Test]
    public function a_fresh_webhook_updates_the_status_then_records_it_and_queues_a_sync(): void
    {
        $eventTime = new DateTimeImmutable('-23 hours');
        $this->idempotency->expects('isSuperseded')
            ->with(self::orderId(), WebhookTopic::OrderStatusChanged, self::WEBHOOK_ID)
            ->andReturnFalse();
        $this->orders->expects('updateStatus')->with(self::orderId(), $this->status)->globally()->ordered();
        $this->idempotency->expects('recordProcessed')
            ->with(self::orderId(), WebhookTopic::OrderStatusChanged, self::WEBHOOK_ID, $eventTime)
            ->globally()->ordered();
        $this->dispatcher->expects('dispatchOrderSync')->with(self::orderId())->globally()->ordered();

        $this->receive($eventTime);
    }

    #[Test]
    public function an_order_not_stored_locally_is_synced_and_not_recorded_as_processed(): void
    {
        $this->idempotency->expects('isSuperseded')->andReturnFalse();
        $this->orders->expects('updateStatus')->andThrow(new RecordNotFoundException('order', self::ORDER_ID));
        $this->idempotency->shouldNotReceive('recordProcessed');
        $this->dispatcher->expects('dispatchOrderSync')->with(self::orderId());

        $this->receive(new DateTimeImmutable());
    }

    #[Test]
    public function a_stale_webhook_changes_nothing(): void
    {
        $this->expectNoChange();

        $this->receive(new DateTimeImmutable('-25 hours'));
    }

    #[Test]
    public function a_superseded_webhook_changes_nothing(): void
    {
        $this->idempotency->expects('isSuperseded')->andReturnTrue();
        $this->expectNoChange();

        $this->receive(new DateTimeImmutable());
    }

    private function expectNoChange(): void
    {
        $this->orders->shouldNotReceive('updateStatus');
        $this->idempotency->shouldNotReceive('recordProcessed');
        $this->dispatcher->shouldNotReceive('dispatchOrderSync');
    }

    private function receive(DateTimeImmutable $eventTime): void
    {
        new UpdateOrderStatusUseCase(
            $this->orders,
            $this->dispatcher,
            $this->idempotency,
            Mockery::mock(LoggerInterface::class)->shouldIgnoreMissing(),
            self::STALENESS_HOURS,
        )->execute(
            new WebhookContextDTO($eventTime, self::WEBHOOK_ID, WebhookTopic::OrderStatusChanged),
            IntId::from(self::ORDER_ID),
            $this->status,
        );
    }

    private static function orderId(): ClosureMatcher
    {
        return Mockery::on(static fn(IntId $id): bool => $id->value === self::ORDER_ID);
    }
}
