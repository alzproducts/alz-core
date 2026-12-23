<?php

declare(strict_types=1);

namespace App\Application\Shopwired\SaleManagement\UseCases;

use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Contracts\Shopwired\SaleReconciliationDispatcherInterface;
use App\Application\Contracts\Shopwired\SaleSettingsRepositoryInterface;
use App\Application\Shopwired\Services\ProductSyncService;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Catalog\Product\Enums\ProductInclude;
use App\Domain\Catalog\Product\ValueObjects\ProductView;
use App\Domain\Catalog\Product\ValueObjects\SaleSettings;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Data\MissingRequiredDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use Psr\Log\LoggerInterface;

final readonly class ReconcileProductSaleStateUseCase
{
    public function __construct(
        private ProductRepositoryInterface $productRepo,
        private SaleReconciliationDispatcherInterface $dispatcher,
        private SaleSettingsRepositoryInterface $saleSettingsRepo,
        private ProductSyncService $productSync,
        private LoggerInterface $logger,
        private int $saleCategoryId,
    ) {}

    /**
     * @throws ResourceNotFoundException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws InvalidCustomFieldValueException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws RecordNotFoundException
     * @throws MissingRequiredDataException
     */
    public function execute(IntId $productId): void
    {
        $this->logger->info('Reconciling product sale state', ['product_id' => $productId->value]);

        if (! $this->productRepo->hasSaleStateDrift($productId, $this->saleCategoryId)) {
            $this->logger->debug('No sale state drift detected', ['product_id' => $productId->value]);

            return;
        }

        if (! $this->isDriftedAfterRefresh($productId)) {
            $this->logger->debug('No sale state drift to correct after refreshing the product', ['product_id' => $productId->value]);

            return;
        }

        $this->dispatchCorrection($productId);
    }

    /**
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function isDriftedAfterRefresh(IntId $productId): bool
    {
        try {
            $this->productSync->refreshById($productId->value);
        } catch (ResourceNotAvailableException) {
            $this->logger->info('Product is not in ShopWired, sale state left as it is', ['product_id' => $productId->value]);

            return false;
        }

        return $this->productRepo->hasSaleStateDrift($productId, $this->saleCategoryId);
    }

    /**
     * @throws ResourceNotFoundException
     * @throws InvalidCustomFieldValueException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws RecordNotFoundException
     * @throws MissingRequiredDataException
     */
    private function dispatchCorrection(IntId $productId): void
    {
        $view = $this->productRepo->findDetailedProductView($productId, [ProductInclude::CustomFields]);

        if ($view->hasAnySale) {
            $this->addMissingSaleSettings($view);
            $this->dispatcher->dispatchAddToSale($productId);
        } else {
            $this->dispatcher->dispatchRemoveFromSale($productId);
        }

        $this->logger->info('Sale state drift detected, dispatched correction', [
            'product_id' => $productId->value,
            'correction' => $view->hasAnySale ? 'add_to_sale' : 'remove_from_sale',
        ]);
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function addMissingSaleSettings(ProductView $view): void
    {
        if ($this->saleSettingsRepo->findByProduct($view->id) !== null) {
            return;
        }

        $this->saleSettingsRepo->save($view->id, self::backfillLegacySaleSettingsFromView($view));

        $this->logger->info('Added missing sale settings from the sale fields', ['product_id' => $view->id->value]);
    }

    private static function backfillLegacySaleSettingsFromView(ProductView $view): SaleSettings
    {
        return SaleSettings::fromTypedCustomFieldsOrReason($view->customFields, 'Reconciliation');
    }
}
