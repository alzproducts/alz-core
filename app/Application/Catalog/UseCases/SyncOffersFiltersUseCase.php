<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Application\Catalog\Commands\ProductFilterChangeCommand;
use App\Application\Contracts\Catalog\CatalogSyncDispatcherInterface;
use App\Application\Contracts\Catalog\OffersFilterQueryRepositoryInterface;
use App\Domain\Catalog\Product\Enums\OffersFilterValue;
use App\Domain\Catalog\Product\ValueObjects\FilterValueChange;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Data\InvalidEnumValueException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use Override;
use Psr\Log\LoggerInterface;

/**
 * @extends AbstractDriftSyncUseCase<ProductFilterChangeCommand>
 */
final readonly class SyncOffersFiltersUseCase extends AbstractDriftSyncUseCase
{
    public function __construct(
        private OffersFilterQueryRepositoryInterface $offersFilterRepo,
        private CatalogSyncDispatcherInterface $dispatcher,
        LoggerInterface $logger,
    ) {
        parent::__construct($logger);
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidEnumValueException
     */
    public function execute(): void
    {
        $this->logger->info("{$this->syncName()}: checking for drift");

        $this->process();
    }

    /** @return list<ProductFilterChangeCommand> */
    #[Override]
    protected function fetchDrift(): array
    {
        return $this->offersFilterRepo->getProductsWithChangedOffersFilters();
    }

    #[Override]
    protected function dispatchOne(object $item): void
    {
        /** @var ProductFilterChangeCommand $item */
        $this->dispatcher->dispatchFilterValueChange(
            $item->productId,
            $item->optionNo,
            self::onSaleChange($item),
        );
    }

    private static function onSaleChange(ProductFilterChangeCommand $item): FilterValueChange
    {
        $onSale = OffersFilterValue::OnSale->value;

        return \in_array($onSale, $item->desiredFilterValues, true)
            ? FilterValueChange::add($onSale)
            : FilterValueChange::remove($onSale);
    }

    #[Override]
    protected function syncName(): string
    {
        return 'SyncOffersFilters';
    }
}
