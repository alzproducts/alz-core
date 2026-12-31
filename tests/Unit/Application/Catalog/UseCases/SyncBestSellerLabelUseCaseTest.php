<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Catalog\UseCases;

use App\Application\Catalog\BestSellerLabels\BestSellerLabelChangesResult;
use App\Application\Catalog\Enums\CustomLabelField;
use App\Application\Catalog\UseCases\SyncBestSellerLabelUseCase;
use App\Application\Contracts\Catalog\CatalogSyncDispatcherInterface;
use App\Application\Contracts\Catalog\ProductViewQueryRepositoryInterface;
use App\Domain\ValueObjects\IntId;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

#[CoversClass(SyncBestSellerLabelUseCase::class)]
final class SyncBestSellerLabelUseCaseTest extends TestCase
{
    private ProductViewQueryRepositoryInterface&MockInterface $productViews;

    private CatalogSyncDispatcherInterface&MockInterface $dispatcher;

    private LoggerInterface&MockInterface $logger;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->productViews = Mockery::mock(ProductViewQueryRepositoryInterface::class);
        $this->dispatcher = Mockery::mock(CatalogSyncDispatcherInterface::class);
        $this->logger = Mockery::mock(LoggerInterface::class);
        $this->logger->expects('info')->with('SyncBestSellerLabel: checking for drift');
    }

    #[Test]
    public function labels_new_best_sellers_and_clears_the_label_of_former_ones(): void
    {
        $dispatched = [];
        $this->dispatcher->shouldReceive('dispatchLabelUpdate')->andReturnUsing(
            static function (IntId $productId, CustomLabelField $field, ?string $label) use (&$dispatched): void {
                $dispatched[] = [$productId->value, $field, $label];
            },
        );
        $this->logger->expects('info')->with('SyncBestSellerLabel: dispatched drift corrections', [
            'count' => 3,
            'dispatched_add' => 2,
            'dispatched_remove' => 1,
        ]);

        $this->sync(new BestSellerLabelChangesResult(
            toAdd: [IntId::from(1001), IntId::from(1002)],
            toRemove: [IntId::from(1003)],
        ));

        self::assertSame([
            [1001, CustomLabelField::BestSellers, 'Best Sellers'],
            [1002, CustomLabelField::BestSellers, 'Best Sellers'],
            [1003, CustomLabelField::BestSellers, null],
        ], $dispatched);
    }

    #[Test]
    public function dispatches_nothing_when_every_label_is_already_right(): void
    {
        $this->dispatcher->shouldNotReceive('dispatchLabelUpdate');
        $this->logger->expects('info')->with('SyncBestSellerLabel: no drift detected');

        $this->sync(new BestSellerLabelChangesResult(toAdd: [], toRemove: []));
    }

    private function sync(BestSellerLabelChangesResult $changes): void
    {
        $this->productViews->expects('findBestSellerLabelChanges')->andReturn($changes);

        new SyncBestSellerLabelUseCase($this->productViews, $this->dispatcher, $this->logger)->execute();
    }
}
