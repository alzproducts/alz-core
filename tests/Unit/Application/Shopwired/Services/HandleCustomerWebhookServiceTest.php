<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Shopwired\Services;

use App\Application\Contracts\Shopwired\CustomerRepositoryInterface;
use App\Application\Contracts\Shopwired\CustomerWebhookEventResolverInterface;
use App\Application\Contracts\Shopwired\CustomerWebhookParserInterface;
use App\Application\Contracts\Shopwired\ShopwiredSyncDispatcherInterface;
use App\Application\Contracts\Shopwired\WebhookIdempotencyServiceInterface;
use App\Application\Shopwired\DTOs\RawWebhookPayloadDTO;
use App\Application\Shopwired\DTOs\WebhookCustomerResultDTO;
use App\Application\Shopwired\Enums\WebhookTopic;
use App\Application\Shopwired\Services\HandleCustomerWebhookService;
use App\Application\Shopwired\UseCases\Webhooks\DeleteCustomerUseCase;
use App\Application\Shopwired\UseCases\Webhooks\SyncCustomerUseCase;
use App\Domain\Customer\Enums\CustomerWebhookIntent;
use App\Domain\Customer\ValueObjects\Customer;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Data\InvalidEnumValueException;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;
use Mockery;
use Mockery\Matcher\Closure as ClosureMatcher;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Tests\TestCase;

#[CoversClass(HandleCustomerWebhookService::class)]
#[CoversClass(SyncCustomerUseCase::class)]
#[CoversClass(DeleteCustomerUseCase::class)]
final class HandleCustomerWebhookServiceTest extends TestCase
{
    private const int WEBHOOK_ID = 7373;

    private const int CUSTOMER_ID = 4242;

    private const array DATA = ['object' => ['id' => self::CUSTOMER_ID]];

    private CustomerRepositoryInterface&MockInterface $customers;

    private ShopwiredSyncDispatcherInterface&MockInterface $dispatcher;

    private WebhookIdempotencyServiceInterface&MockInterface $idempotency;

    private CustomerWebhookParserInterface&MockInterface $parser;

    private CustomerWebhookEventResolverInterface&MockInterface $resolver;

    private HandleCustomerWebhookService $service;

    private DateTimeImmutable $eventTime;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->customers = Mockery::mock(CustomerRepositoryInterface::class);
        $this->dispatcher = Mockery::mock(ShopwiredSyncDispatcherInterface::class);
        $this->idempotency = Mockery::mock(WebhookIdempotencyServiceInterface::class);
        $this->parser = Mockery::mock(CustomerWebhookParserInterface::class);
        $this->resolver = Mockery::mock(CustomerWebhookEventResolverInterface::class);
        $this->eventTime = new DateTimeImmutable();

        $logger = new NullLogger();
        $this->service = new HandleCustomerWebhookService(
            new SyncCustomerUseCase($this->customers, $this->dispatcher, $this->idempotency, $logger, webhookStalenessHours: 24),
            new DeleteCustomerUseCase($this->customers, $logger),
            $this->parser,
            $this->resolver,
        );
    }

    #[Test]
    public function an_updated_customer_is_saved_with_its_present_embeds_and_queued_for_a_full_sync(): void
    {
        $customer = self::customer();
        $this->resolves(WebhookTopic::CustomerUpdated, CustomerWebhookIntent::Sync);
        $this->parser->expects('parseCustomer')->with(self::DATA)->andReturn(new WebhookCustomerResultDTO($customer, ['address']));
        $this->idempotency->expects('isSuperseded')
            ->with(self::customerId(), WebhookTopic::CustomerUpdated, self::WEBHOOK_ID)
            ->andReturnFalse();
        $this->customers->expects('saveFromWebhook')->with($customer, ['address']);
        $this->idempotency->expects('recordProcessed')
            ->with(self::customerId(), WebhookTopic::CustomerUpdated, self::WEBHOOK_ID, $this->eventTime);
        $this->dispatcher->expects('dispatchCustomerSync')->with(self::customerId());

        $this->receive(WebhookTopic::CustomerUpdated->value);
    }

    #[Test]
    public function an_update_older_than_one_already_processed_is_not_saved(): void
    {
        $this->resolves(WebhookTopic::CustomerUpdated, CustomerWebhookIntent::Sync);
        $this->parser->expects('parseCustomer')->andReturn(new WebhookCustomerResultDTO(self::customer(), []));
        $this->idempotency->expects('isSuperseded')->andReturnTrue();
        $this->customers->shouldNotReceive('saveFromWebhook');
        $this->dispatcher->shouldNotReceive('dispatchCustomerSync');

        $this->receive(WebhookTopic::CustomerUpdated->value);
    }

    #[Test]
    public function a_deleted_customer_is_removed_and_never_parsed_or_saved(): void
    {
        $this->resolves(WebhookTopic::CustomerDeleted, CustomerWebhookIntent::Deleted);
        $this->parser->shouldNotReceive('parseCustomer');
        $this->customers->shouldNotReceive('saveFromWebhook');
        $this->customers->expects('deleteByExternalId')->with(self::customerId());

        $this->receive(WebhookTopic::CustomerDeleted->value);
    }

    #[Test]
    public function deleting_a_customer_already_gone_is_accepted(): void
    {
        $this->resolves(WebhookTopic::CustomerDeleted, CustomerWebhookIntent::Deleted);
        $this->customers->expects('deleteByExternalId')->andThrow(new RecordNotFoundException('Customer', self::CUSTOMER_ID));

        $this->receive(WebhookTopic::CustomerDeleted->value);
    }

    #[Test]
    public function rejects_a_topic_outside_the_webhook_topic_enum(): void
    {
        $this->resolver->expects('resolve')->with('customer.unknown')->andReturn(CustomerWebhookIntent::Sync);
        $this->parser->shouldNotReceive('parseCustomer');

        $this->expectException(InvalidEnumValueException::class);

        $this->receive('customer.unknown');
    }

    private function resolves(WebhookTopic $topic, CustomerWebhookIntent $intent): void
    {
        $this->resolver->expects('resolve')->with($topic->value)->andReturn($intent);
    }

    private function receive(string $topic): void
    {
        $this->service->execute(new RawWebhookPayloadDTO($this->eventTime, self::WEBHOOK_ID, $topic, self::CUSTOMER_ID, self::DATA));
    }

    private static function customerId(): ClosureMatcher
    {
        return Mockery::on(static fn(IntId $id): bool => $id->value === self::CUSTOMER_ID);
    }

    private static function customer(): Customer
    {
        return new Customer(
            id: self::CUSTOMER_ID,
            createdAt: new DateTimeImmutable('2026-01-01'),
            email: 'customer@example.com',
            firstName: 'Test',
            lastName: 'Customer',
            companyName: null,
            isTrade: false,
            isActive: true,
            isCreditEnabled: null,
            phone: null,
            mobilePhone: null,
            acceptsMarketing: false,
            address: null,
            notes: null,
        );
    }
}
