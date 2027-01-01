<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Shopwired\Services;

use App\Application\Contracts\Shopwired\BrandRepositoryInterface;
use App\Application\Contracts\Shopwired\BrandWebhookEventResolverInterface;
use App\Application\Contracts\Shopwired\BrandWebhookParserInterface;
use App\Application\Contracts\Shopwired\ShopwiredSyncDispatcherInterface;
use App\Application\Contracts\Shopwired\WebhookIdempotencyServiceInterface;
use App\Application\Shopwired\DTOs\RawWebhookPayloadDTO;
use App\Application\Shopwired\DTOs\WebhookBrandResultDTO;
use App\Application\Shopwired\Enums\WebhookTopic;
use App\Application\Shopwired\Services\HandleBrandWebhookService;
use App\Application\Shopwired\UseCases\Webhooks\DeleteBrandUseCase;
use App\Application\Shopwired\UseCases\Webhooks\SyncBrandUseCase;
use App\Domain\Catalog\Brand\Enums\BrandWebhookIntent;
use App\Domain\Catalog\Brand\ValueObjects\Brand;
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

#[CoversClass(HandleBrandWebhookService::class)]
final class HandleBrandWebhookServiceTest extends TestCase
{
    private const int WEBHOOK_ID = 7373;

    private const int BRAND_ID = 4242;

    private const array DATA = ['object' => ['id' => self::BRAND_ID]];

    private BrandRepositoryInterface&MockInterface $brands;

    private ShopwiredSyncDispatcherInterface&MockInterface $dispatcher;

    private WebhookIdempotencyServiceInterface&MockInterface $idempotency;

    private BrandWebhookParserInterface&MockInterface $parser;

    private BrandWebhookEventResolverInterface&MockInterface $resolver;

    private HandleBrandWebhookService $service;

    private DateTimeImmutable $eventTime;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->brands = Mockery::mock(BrandRepositoryInterface::class);
        $this->dispatcher = Mockery::mock(ShopwiredSyncDispatcherInterface::class);
        $this->idempotency = Mockery::mock(WebhookIdempotencyServiceInterface::class);
        $this->parser = Mockery::mock(BrandWebhookParserInterface::class);
        $this->resolver = Mockery::mock(BrandWebhookEventResolverInterface::class);
        $this->eventTime = new DateTimeImmutable();

        $logger = new NullLogger();
        $this->service = new HandleBrandWebhookService(
            new SyncBrandUseCase($this->brands, $this->dispatcher, $this->idempotency, $logger, webhookStalenessHours: 24),
            new DeleteBrandUseCase($this->brands, $logger),
            $this->parser,
            $this->resolver,
        );
    }

    #[Test]
    public function an_updated_brand_is_saved_with_its_present_embeds_and_queued_for_a_full_sync(): void
    {
        $brand = self::brand();
        $this->resolves(WebhookTopic::BrandUpdated, BrandWebhookIntent::Sync);
        $this->parser->expects('parseBrand')->with(self::DATA)->andReturn(new WebhookBrandResultDTO($brand, ['custom_fields']));
        $this->idempotency->expects('isSuperseded')
            ->with(self::brandId(), WebhookTopic::BrandUpdated, self::WEBHOOK_ID)
            ->andReturnFalse();
        $this->brands->expects('saveFromWebhook')->with($brand, ['custom_fields']);
        $this->idempotency->expects('recordProcessed')
            ->with(self::brandId(), WebhookTopic::BrandUpdated, self::WEBHOOK_ID, $this->eventTime);
        $this->dispatcher->expects('dispatchBrandSync')->with(self::brandId());

        $this->receive(WebhookTopic::BrandUpdated->value);
    }

    #[Test]
    public function a_deleted_brand_is_removed_and_never_parsed_or_saved(): void
    {
        $this->resolves(WebhookTopic::BrandDeleted, BrandWebhookIntent::Deleted);
        $this->parser->shouldNotReceive('parseBrand');
        $this->brands->shouldNotReceive('saveFromWebhook');
        $this->brands->expects('deleteByExternalId')->with(self::brandId());

        $this->receive(WebhookTopic::BrandDeleted->value);
    }

    #[Test]
    public function rejects_a_topic_outside_the_webhook_topic_enum(): void
    {
        $this->resolver->expects('resolve')->with('brand.unknown')->andReturn(BrandWebhookIntent::Sync);
        $this->parser->shouldNotReceive('parseBrand');

        $this->expectException(InvalidEnumValueException::class);

        $this->receive('brand.unknown');
    }

    private function resolves(WebhookTopic $topic, BrandWebhookIntent $intent): void
    {
        $this->resolver->expects('resolve')->with($topic->value)->andReturn($intent);
    }

    private function receive(string $topic): void
    {
        $this->service->execute(new RawWebhookPayloadDTO($this->eventTime, self::WEBHOOK_ID, $topic, self::BRAND_ID, self::DATA));
    }

    private static function brandId(): ClosureMatcher
    {
        return Mockery::on(static fn(IntId $id): bool => $id->value === self::BRAND_ID);
    }

    private static function brand(): Brand
    {
        return new Brand(
            id: self::BRAND_ID,
            createdAt: new DateTimeImmutable('2026-01-01'),
            title: 'Test Brand',
            description: null,
            slug: 'test-brand',
            url: '/brands/test-brand',
            active: true,
            featured: false,
            sortOrder: 1,
            metaTitle: null,
            metaKeywords: null,
            metaDescription: null,
        );
    }
}
