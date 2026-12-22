<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Inventory\UseCases;

use App\Application\Contracts\Linnworks\InventoryClientInterface;
use App\Application\Contracts\Linnworks\InventoryUpdateClientInterface;
use App\Application\Contracts\LockManagerInterface;
use App\Application\Contracts\Operations\SkuChangeRepositoryInterface;
use App\Application\Contracts\Shopwired\BasicProductUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductClientInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Inventory\Enums\SkuChangeStatus;
use App\Application\Inventory\Services\SkuRenameRecoveryService;
use App\Application\Inventory\UseCases\UpdateSkuUseCase;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductVariation;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Inventory\SkuGenerationFailedException;
use App\Domain\Exceptions\Inventory\SkuUpdateFailedException;
use App\Domain\Inventory\Commands\UpdateSkuCommand;
use App\Domain\Inventory\Enums\SkuUpdateReason;
use App\Domain\Notifications\Events\ManagerAlertEvent;
use DateTimeImmutable;
use Illuminate\Contracts\Events\Dispatcher;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Tests\TestCase;
use Throwable;

#[CoversClass(UpdateSkuUseCase::class)]
#[CoversClass(SkuRenameRecoveryService::class)]
final class UpdateSkuUseCaseTest extends TestCase
{
    private const string AUDIT_ID = 'audit-id';

    private const int PRODUCT_ID = 500;

    private const int VARIATION_ID = 501;

    /** @var list<ManagerAlertEvent> */
    private array $alerts = [];

    private InventoryClientInterface&MockInterface $inventoryClient;

    private InventoryUpdateClientInterface&MockInterface $inventoryUpdateClient;

    private BasicProductUpdateClientInterface&MockInterface $shopwiredClient;

    private ProductRepositoryInterface&MockInterface $productRepository;

    private ProductClientInterface&MockInterface $productClient;

    private SkuChangeRepositoryInterface&MockInterface $auditRepository;

    private LockManagerInterface&MockInterface $lockManager;

    private LoggerInterface&MockInterface $logger;

    private UpdateSkuUseCase $useCase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->inventoryClient = Mockery::mock(InventoryClientInterface::class)->shouldIgnoreMissing();
        $this->inventoryUpdateClient = Mockery::mock(InventoryUpdateClientInterface::class)->shouldIgnoreMissing();
        $this->shopwiredClient = Mockery::mock(BasicProductUpdateClientInterface::class);
        $this->productRepository = Mockery::mock(ProductRepositoryInterface::class);
        $this->productRepository->allows('getBasicProduct')->andReturn(self::variation('OLD-SKU'))->byDefault();
        $this->productClient = Mockery::mock(ProductClientInterface::class);
        $this->auditRepository = Mockery::mock(SkuChangeRepositoryInterface::class);
        $this->lockManager = Mockery::mock(LockManagerInterface::class);
        $this->logger = Mockery::mock(LoggerInterface::class)->shouldIgnoreMissing();

        $this->lockManager->shouldReceive('withLock')
            ->andReturnUsing(static fn(string $name, int $timeout, int $hold, callable $callback) => $callback());

        $events = Mockery::mock(Dispatcher::class);
        $events->allows('dispatch')->andReturnUsing(function (ManagerAlertEvent $event): void {
            $this->alerts[] = $event;
        });

        $this->useCase = new UpdateSkuUseCase(
            $this->inventoryClient,
            $this->inventoryUpdateClient,
            $this->shopwiredClient,
            $this->productRepository,
            $this->auditRepository,
            new SkuRenameRecoveryService(
                $this->inventoryUpdateClient,
                $this->productClient,
                $this->auditRepository,
                $events,
                $this->logger,
            ),
            $this->lockManager,
            $this->logger,
        );
    }

    #[Test]
    public function it_updates_sku_with_provided_value(): void
    {
        $command = UpdateSkuCommand::provided(
            oldSku: 'OLD-SKU',
            newSku: Sku::fromTrusted('NEW-SKU'),
            reason: SkuUpdateReason::FixSkuMismatch,
        );

        $this->auditRepository->shouldReceive('create')
            ->once()
            ->andReturn(self::AUDIT_ID);

        $this->inventoryUpdateClient->shouldReceive('updateSku')
            ->once()
            ->withArgs(static fn($old, $new) => $old->value === 'OLD-SKU' && $new->value === 'NEW-SKU');

        $this->shopwiredClient->shouldReceive('update')
            ->once()
            ->withArgs(static fn($cmd) => $cmd->identifier->value === 'OLD-SKU' && $cmd->newSku->value === 'NEW-SKU');

        $this->expectTransition(SkuChangeStatus::Started, SkuChangeStatus::LinnworksRenamed);
        $this->expectTransition(SkuChangeStatus::LinnworksRenamed, SkuChangeStatus::Completed);

        $this->useCase->execute($command);

        $this->assertTrue(true);
    }

    #[Test]
    public function it_generates_sku_when_type_is_generated(): void
    {
        $command = UpdateSkuCommand::generated(
            oldSku: 'OLD-SKU',
            reason: SkuUpdateReason::ShortenLongSku,
        );

        $generatedSku = Sku::fromTrusted('AUTO-12345');

        $this->inventoryClient->shouldReceive('getNewItemNumber')
            ->once()
            ->andReturn($generatedSku);

        $this->auditRepository->shouldReceive('create')
            ->once()
            ->andReturn(self::AUDIT_ID);

        $this->inventoryUpdateClient->shouldReceive('updateSku')
            ->once()
            ->withArgs(static fn($old, $new) => $new->value === 'AUTO-12345');

        $this->shopwiredClient->shouldReceive('update')
            ->once();

        $this->expectTransition(SkuChangeStatus::Started, SkuChangeStatus::LinnworksRenamed);
        $this->expectTransition(SkuChangeStatus::LinnworksRenamed, SkuChangeStatus::Completed);

        $this->useCase->execute($command);

        $this->assertTrue(true);
    }

    #[Test]
    public function it_throws_sku_generation_failed_when_auto_generate_fails(): void
    {
        $command = UpdateSkuCommand::generated(
            oldSku: 'OLD-SKU',
            reason: SkuUpdateReason::ShortenLongSku,
        );

        $this->inventoryClient->shouldReceive('getNewItemNumber')
            ->once()
            ->andThrow(new ExternalServiceUnavailableException('Linnworks'));

        $this->expectException(SkuGenerationFailedException::class);

        $this->useCase->execute($command);
    }

    #[Test]
    public function it_records_error_and_rethrows_when_linnworks_update_fails(): void
    {
        $command = UpdateSkuCommand::provided(
            oldSku: 'OLD-SKU',
            newSku: Sku::fromTrusted('NEW-SKU'),
            reason: SkuUpdateReason::Other,
        );

        $this->auditRepository->shouldReceive('create')
            ->once()
            ->andReturn(self::AUDIT_ID);

        $originalException = new ExternalServiceUnavailableException('Linnworks');

        $this->inventoryUpdateClient->shouldReceive('updateSku')
            ->once()
            ->andThrow($originalException);

        $this->auditRepository->expects('transition')
            ->with(self::AUDIT_ID, SkuChangeStatus::Started, SkuChangeStatus::Failed, Mockery::pattern('/Linnworks failed/'))
            ->andReturn(true);

        $this->expectException(ExternalServiceUnavailableException::class);

        $this->useCase->execute($command);
    }

    #[Test]
    public function records_the_change_as_undone_when_the_linnworks_undo_succeeds(): void
    {
        $this->expectLinnworksRename();
        $this->expectLinnworksUndo();
        $this->shopwiredFailsWith(new InvalidApiRequestException('Shopwired', 'Error'));
        $this->expectTransition(SkuChangeStatus::Started, SkuChangeStatus::LinnworksRenamed);
        $this->expectTransition(SkuChangeStatus::LinnworksRenamed, SkuChangeStatus::Undone);

        $this->assertRenameFails();
    }

    #[Test]
    public function raises_no_alert_when_the_undo_succeeds(): void
    {
        $this->allowAnyTransition();
        $this->expectLinnworksRename();
        $this->expectLinnworksUndo();
        $this->shopwiredFailsWith(new InvalidApiRequestException('Shopwired', 'Error'));

        $this->assertRenameFails();

        self::assertSame([], $this->alerts);
    }

    /**
     * @return iterable<string, array{Throwable, string}>
     */
    public static function undoFailures(): iterable
    {
        yield 'linnworks refused' => [new InvalidApiRequestException('Linnworks', 'Error'), 'NEW-SKU'];
        yield 'linnworks unclear' => [new ExternalServiceUnavailableException('Linnworks'), 'not confirmed'];
    }

    #[Test]
    #[DataProvider('undoFailures')]
    public function alerts_managers_when_the_undo_fails(Throwable $undoError, string $linnworksSku): void
    {
        $this->expectLinnworksRename();
        $this->inventoryUpdateClient->expects('updateSku')
            ->withArgs(static fn(Sku $from, Sku $to): bool => $from->value === 'NEW-SKU' && $to->value === 'OLD-SKU')
            ->andThrow($undoError);
        $this->shopwiredFailsWith(new InvalidApiRequestException('Shopwired', 'Error'));
        $this->expectTransition(SkuChangeStatus::Started, SkuChangeStatus::LinnworksRenamed);
        $this->expectTransition(SkuChangeStatus::LinnworksRenamed, SkuChangeStatus::UndoFailed);

        $this->assertRenameFails();

        self::assertCount(1, $this->alerts);
        self::assertSame($linnworksSku, $this->alerts[0]->context['linnworks_sku']);
        self::assertSame('OLD-SKU', $this->alerts[0]->context['shopwired_sku']);
    }

    /**
     * @return iterable<string, array{Product|ProductVariation, Product}>
     */
    public static function productsLiveUnderTheNewSku(): iterable
    {
        yield 'variation' => [self::variation('OLD-SKU'), self::product('PARENT', [self::variation('NEW-SKU')])];
        yield 'product' => [self::product('OLD-SKU'), self::product('NEW-SKU')];
    }

    #[Test]
    #[DataProvider('productsLiveUnderTheNewSku')]
    public function completes_when_shopwired_already_holds_the_new_sku(Product|ProductVariation $local, Product $live): void
    {
        $this->productRepository->allows('getBasicProduct')->andReturn($local);
        $this->expectLinnworksRename();
        $this->shopwiredFailsWith(new ExternalServiceUnavailableException('Shopwired'));
        $this->productClient->expects('getProductById')->with(self::PRODUCT_ID, false)->andReturn($live);
        $this->expectTransition(SkuChangeStatus::Started, SkuChangeStatus::LinnworksRenamed);
        $this->expectTransition(SkuChangeStatus::LinnworksRenamed, SkuChangeStatus::Completed);

        $this->useCase->execute(self::renameCommand());

        self::assertSame([], $this->alerts);
    }

    #[Test]
    public function undoes_when_shopwired_still_holds_the_old_sku(): void
    {
        $this->expectLinnworksRename();
        $this->expectLinnworksUndo();
        $this->shopwiredFailsWith(new ExternalServiceUnavailableException('Shopwired'));
        $this->productClient->expects('getProductById')
            ->with(self::PRODUCT_ID, false)
            ->andReturn(self::product('PARENT', [self::variation('OLD-SKU')]));
        $this->expectTransition(SkuChangeStatus::Started, SkuChangeStatus::LinnworksRenamed);
        $this->expectTransition(SkuChangeStatus::LinnworksRenamed, SkuChangeStatus::Undone);

        $this->assertRenameFails();

        self::assertSame([], $this->alerts);
    }

    #[Test]
    public function alerts_managers_when_shopwired_cannot_be_read_back(): void
    {
        $this->expectLinnworksRename();
        $this->shopwiredFailsWith(new ExternalServiceUnavailableException('Shopwired'));
        $this->productClient->expects('getProductById')->andThrow(new ExternalServiceUnavailableException('Shopwired'));
        $this->expectTransition(SkuChangeStatus::Started, SkuChangeStatus::LinnworksRenamed);
        $this->expectTransition(SkuChangeStatus::LinnworksRenamed, SkuChangeStatus::Unconfirmed);

        $this->assertRenameFails();

        self::assertCount(1, $this->alerts);
        self::assertSame('NEW-SKU', $this->alerts[0]->context['linnworks_sku']);
        self::assertSame('not confirmed', $this->alerts[0]->context['shopwired_sku']);
    }

    #[Test]
    public function a_status_that_cannot_be_stored_after_linnworks_is_renamed_is_not_a_retryable_failure(): void
    {
        $this->expectLinnworksRename();
        $this->auditRepository->expects('transition')->andThrow(new ExternalServiceUnavailableException('Database', retryAfter: 5));
        $this->shopwiredClient->shouldNotReceive('update');

        $this->assertRenameFails();
    }

    private static function renameCommand(): UpdateSkuCommand
    {
        return UpdateSkuCommand::provided('OLD-SKU', Sku::fromTrusted('NEW-SKU'), SkuUpdateReason::FixSkuMismatch);
    }

    private function assertRenameFails(): void
    {
        try {
            $this->useCase->execute(self::renameCommand());
            self::fail('The rename did not fail');
        } catch (SkuUpdateFailedException $e) {
            self::assertSame('OLD-SKU', $e->oldSku);
        }
    }

    private function expectLinnworksRename(): void
    {
        $this->auditRepository->expects('create')->andReturn(self::AUDIT_ID);
        $this->inventoryUpdateClient->expects('updateSku')
            ->withArgs(static fn(Sku $from, Sku $to): bool => $from->value === 'OLD-SKU' && $to->value === 'NEW-SKU');
    }

    private function expectLinnworksUndo(): void
    {
        $this->inventoryUpdateClient->expects('updateSku')
            ->withArgs(static fn(Sku $from, Sku $to): bool => $from->value === 'NEW-SKU' && $to->value === 'OLD-SKU');
    }

    private function shopwiredFailsWith(Throwable $error): void
    {
        $this->shopwiredClient->expects('update')->andThrow($error);
    }

    private function expectTransition(SkuChangeStatus $from, SkuChangeStatus $to): void
    {
        $this->auditRepository->expects('transition')
            ->withArgs(static fn(string $id, SkuChangeStatus $actualFrom, SkuChangeStatus $actualTo): bool => $id === self::AUDIT_ID
                && $actualFrom === $from
                && $actualTo === $to)
            ->andReturn(true);
    }

    private function allowAnyTransition(): void
    {
        $this->auditRepository->allows('transition')->andReturn(true);
    }

    private static function variation(string $sku): ProductVariation
    {
        return new ProductVariation(
            id: self::VARIATION_ID,
            productExternalId: self::PRODUCT_ID,
            sku: $sku,
            priceOverride: null,
            costPrice: null,
            salePrice: null,
            stock: 0,
            weight: null,
            gtin: null,
            mpn: null,
            imageIndex: null,
        );
    }

    /**
     * @param list<ProductVariation> $variations
     */
    private static function product(string $sku, array $variations = []): Product
    {
        return new Product(
            id: self::PRODUCT_ID,
            sku: $sku,
            gtin: null,
            title: 'Test Product',
            description: null,
            slug: 'test-product',
            url: 'https://example.com/test-product',
            price: 29.99,
            costPrice: null,
            salePrice: null,
            comparePrice: null,
            stock: 0,
            isActive: true,
            vatExclusive: false,
            vatRelief: false,
            weight: null,
            metaTitle: null,
            metaDescription: null,
            categoryIds: [],
            variations: $variations,
            images: [],
            rawCustomFields: [],
            customFields: CustomFieldValueList::empty(),
            rawFilters: [],
            filters: [],
            sortOrder: null,
            createdAt: new DateTimeImmutable(),
            updatedAt: new DateTimeImmutable(),
        );
    }
}
