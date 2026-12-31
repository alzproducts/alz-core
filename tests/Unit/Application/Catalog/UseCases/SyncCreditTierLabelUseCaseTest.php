<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Catalog\UseCases;

use App\Application\Catalog\DTOs\CreditTierLabelChangeDTO;
use App\Application\Catalog\Enums\CreditTier;
use App\Application\Catalog\Enums\CustomLabelField;
use App\Application\Catalog\UseCases\SyncCreditTierLabelUseCase;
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

#[CoversClass(SyncCreditTierLabelUseCase::class)]
final class SyncCreditTierLabelUseCaseTest extends TestCase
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
        $this->logger->expects('info')->with('SyncCreditTierLabel: checking for drift');
    }

    #[Test]
    public function sets_the_label_of_each_new_tier_and_clears_it_for_products_without_one(): void
    {
        $dispatched = [];
        $this->dispatcher->shouldReceive('dispatchLabelUpdate')->andReturnUsing(
            static function (IntId $productId, CustomLabelField $field, ?string $label) use (&$dispatched): void {
                $dispatched[] = [$productId->value, $field, $label];
            },
        );
        $this->logger->expects('info')->with('SyncCreditTierLabel: dispatched drift corrections', [
            'count' => 5,
            'dispatched_tier1' => 2,
            'dispatched_tier2' => 1,
            'dispatched_tier3' => 1,
            'dispatched_cleared' => 1,
        ]);

        $this->sync([
            new CreditTierLabelChangeDTO(IntId::from(1001), CreditTier::Tier1),
            new CreditTierLabelChangeDTO(IntId::from(1002), CreditTier::Tier2),
            new CreditTierLabelChangeDTO(IntId::from(1003), CreditTier::Tier3),
            new CreditTierLabelChangeDTO(IntId::from(1004), null),
            new CreditTierLabelChangeDTO(IntId::from(1005), CreditTier::Tier1),
        ]);

        self::assertSame([
            [1001, CustomLabelField::CreditTier, 'Credit - Tier 1'],
            [1002, CustomLabelField::CreditTier, 'Credit - Tier 2'],
            [1003, CustomLabelField::CreditTier, 'Credit - Tier 3'],
            [1004, CustomLabelField::CreditTier, null],
            [1005, CustomLabelField::CreditTier, 'Credit - Tier 1'],
        ], $dispatched);
    }

    #[Test]
    public function dispatches_nothing_when_every_label_is_already_right(): void
    {
        $this->dispatcher->shouldNotReceive('dispatchLabelUpdate');
        $this->logger->expects('info')->with('SyncCreditTierLabel: no drift detected');

        $this->sync([]);
    }

    /**
     * @param list<CreditTierLabelChangeDTO> $changes
     */
    private function sync(array $changes): void
    {
        $this->productViews->expects('findCreditTierChanges')->andReturn($changes);

        new SyncCreditTierLabelUseCase($this->productViews, $this->dispatcher, $this->logger)->execute();
    }
}
