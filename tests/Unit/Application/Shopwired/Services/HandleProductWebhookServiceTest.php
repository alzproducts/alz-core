<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Shopwired\Services;

use App\Application\Contracts\Shopwired\ProductWebhookEventResolverInterface;
use App\Application\Contracts\Shopwired\ProductWebhookParserInterface;
use App\Application\Shopwired\DTOs\RawWebhookPayloadDTO;
use App\Application\Shopwired\DTOs\StockChangeDataDTO;
use App\Application\Shopwired\DTOs\StockChangeDTO;
use App\Application\Shopwired\DTOs\WebhookContextDTO;
use App\Application\Shopwired\DTOs\WebhookProductResultDTO;
use App\Application\Shopwired\Enums\WebhookTopic;
use App\Application\Shopwired\Services\HandleProductWebhookService;
use App\Application\Shopwired\UseCases\Webhooks\DeleteProductUseCase;
use App\Application\Shopwired\UseCases\Webhooks\SyncProductUseCase;
use App\Application\Shopwired\UseCases\Webhooks\UpdateProductStockUseCase;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\Product\Enums\ProductWebhookIntent;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Exceptions\Data\InvalidEnumValueException;
use App\Domain\Exceptions\Data\InvalidSkuException;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(HandleProductWebhookService::class)]
#[Group('bypass-finals')]
final class HandleProductWebhookServiceTest extends TestCase
{
    private const int WEBHOOK_ID = 7373;

    private const int PRODUCT_ID = 123456;

    private const array DATA = ['object' => ['id' => self::PRODUCT_ID]];

    private SyncProductUseCase&MockInterface $syncProduct;

    private UpdateProductStockUseCase&MockInterface $updateStock;

    private DeleteProductUseCase&MockInterface $deleteProduct;

    private ProductWebhookParserInterface&MockInterface $parser;

    private ProductWebhookEventResolverInterface&MockInterface $resolver;

    private HandleProductWebhookService $service;

    private DateTimeImmutable $eventTime;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->syncProduct = Mockery::mock(SyncProductUseCase::class);
        $this->updateStock = Mockery::mock(UpdateProductStockUseCase::class);
        $this->deleteProduct = Mockery::mock(DeleteProductUseCase::class);
        $this->parser = Mockery::mock(ProductWebhookParserInterface::class);
        $this->resolver = Mockery::mock(ProductWebhookEventResolverInterface::class);
        $this->eventTime = new DateTimeImmutable('2026-12-01T10:00:00+00:00');

        $this->service = new HandleProductWebhookService(
            $this->syncProduct,
            $this->updateStock,
            $this->deleteProduct,
            $this->parser,
            $this->resolver,
        );
    }

    #[Test]
    public function sync_intent_syncs_the_parsed_product_with_its_present_embeds(): void
    {
        $this->resolves(WebhookTopic::ProductUpdated, ProductWebhookIntent::Sync);
        $product = self::product();
        $this->parser->expects('parseProduct')->with(self::DATA)
            ->andReturn(new WebhookProductResultDTO($product, ['variations', 'images']));
        $this->syncProduct->expects('execute')->with(
            Mockery::on(fn(WebhookContextDTO $context): bool => $this->isContext($context, WebhookTopic::ProductUpdated)),
            $product,
            ['variations', 'images'],
        );

        $this->service->execute($this->payload(WebhookTopic::ProductUpdated));
    }

    #[Test]
    public function stock_changed_intent_updates_stock_for_the_subject_product_and_parsed_sku(): void
    {
        $this->resolves(WebhookTopic::ProductStockChanged, ProductWebhookIntent::StockChanged);
        $this->parser->expects('parseStockChange')->with(self::DATA)
            ->andReturn(new StockChangeDTO(sku: '  VAR-9  ', isVariation: true, newQuantity: 17));
        $this->parser->shouldNotReceive('parseProduct');
        $this->updateStock->expects('execute')->with(
            Mockery::on(fn(WebhookContextDTO $context): bool => $this->isContext($context, WebhookTopic::ProductStockChanged)),
            Mockery::on(static fn(StockChangeDataDTO $data): bool => $data->productId->value === self::PRODUCT_ID
                && $data->sku->value === 'VAR-9'
                && $data->isVariation
                && $data->newQuantity === 17),
        );

        $this->service->execute($this->payload(WebhookTopic::ProductStockChanged));
    }

    #[Test]
    public function stock_changed_intent_rejects_a_blank_sku_before_updating_stock(): void
    {
        $this->resolves(WebhookTopic::ProductStockChanged, ProductWebhookIntent::StockChanged);
        $this->parser->expects('parseStockChange')
            ->andReturn(new StockChangeDTO(sku: '   ', isVariation: false, newQuantity: 3));
        $this->updateStock->shouldNotReceive('execute');

        $this->expectException(InvalidSkuException::class);

        $this->service->execute($this->payload(WebhookTopic::ProductStockChanged));
    }

    #[Test]
    public function deleted_intent_deletes_the_subject_product_without_parsing(): void
    {
        $this->resolves(WebhookTopic::ProductDeleted, ProductWebhookIntent::Deleted);
        $this->parser->shouldNotReceive('parseProduct');
        $this->parser->shouldNotReceive('parseStockChange');
        $this->deleteProduct->expects('execute')->with(
            self::WEBHOOK_ID,
            Mockery::on(static fn(IntId $id): bool => $id->value === self::PRODUCT_ID),
        );

        $this->service->execute($this->payload(WebhookTopic::ProductDeleted));
    }

    #[Test]
    public function rejects_a_topic_outside_the_webhook_topic_enum(): void
    {
        $this->resolver->expects('resolve')->with('product.unknown')->andReturn(ProductWebhookIntent::Sync);
        $this->parser->shouldNotReceive('parseProduct');
        $this->syncProduct->shouldNotReceive('execute');

        $this->expectException(InvalidEnumValueException::class);

        $this->service->execute(
            new RawWebhookPayloadDTO($this->eventTime, self::WEBHOOK_ID, 'product.unknown', self::PRODUCT_ID, self::DATA),
        );
    }

    private function resolves(WebhookTopic $topic, ProductWebhookIntent $intent): void
    {
        $this->resolver->expects('resolve')->with($topic->value)->andReturn($intent);
    }

    private function payload(WebhookTopic $topic): RawWebhookPayloadDTO
    {
        return new RawWebhookPayloadDTO($this->eventTime, self::WEBHOOK_ID, $topic->value, self::PRODUCT_ID, self::DATA);
    }

    private function isContext(WebhookContextDTO $context, WebhookTopic $topic): bool
    {
        return $context->eventTime === $this->eventTime
            && $context->webhookId === self::WEBHOOK_ID
            && $context->topic === $topic;
    }

    private static function product(): Product
    {
        return new Product(
            id: self::PRODUCT_ID,
            sku: 'MASTER-1',
            gtin: null,
            title: 'Test Product',
            description: null,
            slug: 'test-product',
            url: 'https://example.com/test',
            price: 10.00,
            costPrice: null,
            salePrice: null,
            comparePrice: null,
            stock: 100,
            isActive: true,
            vatExclusive: false,
            vatRelief: false,
            weight: null,
            metaTitle: null,
            metaDescription: null,
            categoryIds: [],
            variations: [],
            images: [],
            rawCustomFields: [],
            customFields: CustomFieldValueList::empty(),
            rawFilters: [],
            filters: [],
            sortOrder: null,
            createdAt: new DateTimeImmutable('2024-01-01'),
            updatedAt: new DateTimeImmutable('2024-01-01'),
        );
    }
}
