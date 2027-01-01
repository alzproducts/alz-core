<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Shopwired\Services;

use App\Application\Contracts\Shopwired\CategoryRepositoryInterface;
use App\Application\Contracts\Shopwired\CategoryWebhookEventResolverInterface;
use App\Application\Contracts\Shopwired\CategoryWebhookParserInterface;
use App\Application\Contracts\Shopwired\ShopwiredSyncDispatcherInterface;
use App\Application\Contracts\Shopwired\WebhookIdempotencyServiceInterface;
use App\Application\Shopwired\DTOs\RawWebhookPayloadDTO;
use App\Application\Shopwired\DTOs\WebhookCategoryResultDTO;
use App\Application\Shopwired\Enums\WebhookTopic;
use App\Application\Shopwired\Services\HandleCategoryWebhookService;
use App\Application\Shopwired\UseCases\Webhooks\DeleteCategoryUseCase;
use App\Application\Shopwired\UseCases\Webhooks\SyncCategoryUseCase;
use App\Domain\Catalog\Category\Enums\CategoryWebhookIntent;
use App\Domain\Catalog\Category\ValueObjects\Category;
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

#[CoversClass(HandleCategoryWebhookService::class)]
final class HandleCategoryWebhookServiceTest extends TestCase
{
    private const int WEBHOOK_ID = 7373;

    private const int CATEGORY_ID = 4242;

    private const array DATA = ['object' => ['id' => self::CATEGORY_ID]];

    private CategoryRepositoryInterface&MockInterface $categories;

    private ShopwiredSyncDispatcherInterface&MockInterface $dispatcher;

    private WebhookIdempotencyServiceInterface&MockInterface $idempotency;

    private CategoryWebhookParserInterface&MockInterface $parser;

    private CategoryWebhookEventResolverInterface&MockInterface $resolver;

    private HandleCategoryWebhookService $service;

    private DateTimeImmutable $eventTime;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->categories = Mockery::mock(CategoryRepositoryInterface::class);
        $this->dispatcher = Mockery::mock(ShopwiredSyncDispatcherInterface::class);
        $this->idempotency = Mockery::mock(WebhookIdempotencyServiceInterface::class);
        $this->parser = Mockery::mock(CategoryWebhookParserInterface::class);
        $this->resolver = Mockery::mock(CategoryWebhookEventResolverInterface::class);
        $this->eventTime = new DateTimeImmutable();

        $logger = new NullLogger();
        $this->service = new HandleCategoryWebhookService(
            new SyncCategoryUseCase($this->categories, $this->dispatcher, $this->idempotency, $logger, webhookStalenessHours: 24),
            new DeleteCategoryUseCase($this->categories, $logger),
            $this->parser,
            $this->resolver,
        );
    }

    #[Test]
    public function an_updated_category_is_saved_with_its_present_embeds_and_queued_for_a_full_sync(): void
    {
        $category = self::category();
        $this->resolves(WebhookTopic::CategoryUpdated, CategoryWebhookIntent::Sync);
        $this->parser->expects('parseCategory')->with(self::DATA)->andReturn(new WebhookCategoryResultDTO($category, ['parents']));
        $this->idempotency->expects('isSuperseded')
            ->with(self::categoryId(), WebhookTopic::CategoryUpdated, self::WEBHOOK_ID)
            ->andReturnFalse();
        $this->categories->expects('saveFromWebhook')->with($category, ['parents']);
        $this->idempotency->expects('recordProcessed')
            ->with(self::categoryId(), WebhookTopic::CategoryUpdated, self::WEBHOOK_ID, $this->eventTime);
        $this->dispatcher->expects('dispatchCategorySync')->with(self::categoryId());

        $this->receive(WebhookTopic::CategoryUpdated->value);
    }

    #[Test]
    public function a_deleted_category_is_removed_and_never_parsed_or_saved(): void
    {
        $this->resolves(WebhookTopic::CategoryDeleted, CategoryWebhookIntent::Deleted);
        $this->parser->shouldNotReceive('parseCategory');
        $this->categories->shouldNotReceive('saveFromWebhook');
        $this->categories->expects('deleteByExternalId')->with(self::categoryId());

        $this->receive(WebhookTopic::CategoryDeleted->value);
    }

    #[Test]
    public function rejects_a_topic_outside_the_webhook_topic_enum(): void
    {
        $this->resolver->expects('resolve')->with('category.unknown')->andReturn(CategoryWebhookIntent::Sync);
        $this->parser->shouldNotReceive('parseCategory');

        $this->expectException(InvalidEnumValueException::class);

        $this->receive('category.unknown');
    }

    private function resolves(WebhookTopic $topic, CategoryWebhookIntent $intent): void
    {
        $this->resolver->expects('resolve')->with($topic->value)->andReturn($intent);
    }

    private function receive(string $topic): void
    {
        $this->service->execute(new RawWebhookPayloadDTO($this->eventTime, self::WEBHOOK_ID, $topic, self::CATEGORY_ID, self::DATA));
    }

    private static function categoryId(): ClosureMatcher
    {
        return Mockery::on(static fn(IntId $id): bool => $id->value === self::CATEGORY_ID);
    }

    private static function category(): Category
    {
        return new Category(
            id: self::CATEGORY_ID,
            createdAt: new DateTimeImmutable('2026-01-01'),
            title: 'Test Category',
            description: null,
            description2: null,
            slug: 'test-category',
            url: '/test-category',
            active: true,
            featured: false,
            tradeOnly: false,
            sortOrder: 1,
            metaTitle: null,
            metaDescription: null,
            metaKeywords: null,
            metaNoIndex: false,
        );
    }
}
