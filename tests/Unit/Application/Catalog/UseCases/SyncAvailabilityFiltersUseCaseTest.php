<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Catalog\UseCases;

use App\Application\Catalog\Commands\ProductFilterChangeCommand;
use App\Application\Catalog\UseCases\SyncAvailabilityFiltersUseCase;
use App\Application\Contracts\Catalog\AvailabilityFilterQueryRepositoryInterface;
use App\Application\Contracts\Catalog\CatalogSyncDispatcherInterface;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Shopwired\Enums\FilterGroupOptionNo;
use Mockery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Tests\TestCase;

#[CoversClass(SyncAvailabilityFiltersUseCase::class)]
final class SyncAvailabilityFiltersUseCaseTest extends TestCase
{
    #[Test]
    public function sends_each_change_to_slot_eleven(): void
    {
        $slot = FilterGroupOptionNo::Availability->value;
        $repository = Mockery::mock(AvailabilityFilterQueryRepositoryInterface::class);
        $repository->allows('getProductsWithChangedAvailabilityFilters')->andReturn([
            new ProductFilterChangeCommand(IntId::from(1001), $slot, ['Available']),
            new ProductFilterChangeCommand(IntId::from(1002), $slot, []),
        ]);
        $sent = [];
        $dispatcher = Mockery::mock(CatalogSyncDispatcherInterface::class);
        $dispatcher->allows('dispatchFilterUpdate')->andReturnUsing(
            static function (IntId $productId, int $optionNo, ?array $values) use (&$sent): void {
                $sent[] = [$productId->value, $optionNo, $values];
            },
        );

        new SyncAvailabilityFiltersUseCase($repository, $dispatcher, new NullLogger())->execute();

        self::assertSame([[1001, 11, ['Available']], [1002, 11, null]], $sent);
    }
}
