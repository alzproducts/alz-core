<?php

declare(strict_types=1);

namespace App\Application\Shopwired\SaleManagement\UseCases;

use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Contracts\Shopwired\SaleReconciliationDispatcherInterface;
use App\Application\Contracts\Shopwired\SaleSettingsRepositoryInterface;
use App\Application\Shopwired\SaleManagement\Resolvers\ProductSaleStateResolver;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Catalog\Product\Enums\ProductInclude;
use App\Domain\Catalog\Product\ValueObjects\ProductView;
use App\Domain\Catalog\Product\ValueObjects\SaleSettings;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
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
        private ProductSaleStateResolver $specification,
        private LoggerInterface $logger,
        private int $saleCategoryId,
    ) {}

    /**
     * @throws ResourceNotFoundException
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
            $this->logger->debug('No sale state drift detected', [
                'product_id' => $productId->value,
            ]);

            return;
        }

        $view = $this->productRepo->findDetailedProductView($productId, [ProductInclude::CustomFields]);
        $result = $this->specification->evaluate($view);

        if (! $result->needsCorrection()) {
            $this->logger->debug('Drift resolved before correction — no action needed', [
                'product_id' => $productId->value,
            ]);

            return;
        }

        $this->logger->info('Sale state drift detected, dispatching corrections', [
            'product_id' => $productId->value,
            'needs_add' => $result->needsAddToSale,
            'needs_remove' => $result->needsRemoveFromSale,
        ]);

        if ($result->needsAddToSale) {
            $dbSettings = $this->saleSettingsRepo->findByProduct($productId);

            if ($dbSettings === null) {
                $dbSettings = self::backfillLegacySaleSettingsFromView($view);
                $this->saleSettingsRepo->save($productId, $dbSettings);
            }

            $this->dispatcher->dispatchAddToSale($productId);
        }

        if ($result->needsRemoveFromSale) {
            $this->dispatcher->dispatchRemoveFromSale($productId);
        }
    }

    private static function backfillLegacySaleSettingsFromView(ProductView $view): SaleSettings
    {
        return SaleSettings::fromTypedCustomFieldsOrReason($view->customFields, 'Reconciliation');
    }
}
