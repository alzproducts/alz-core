<?php

declare(strict_types=1);

namespace App\Application\Shopwired\SaleManagement\UseCases;

use App\Application\Contracts\Shopwired\ProductFieldUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Contracts\Shopwired\ProductUpdateClientInterface;
use App\Application\Contracts\Shopwired\SaleSettingsRepositoryInterface;
use App\Application\Shopwired\Services\ProductSyncService;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Catalog\Product\Resolvers\SaleStateResolver;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductFieldUpdate;
use App\Domain\Catalog\Product\ValueObjects\SaleStateCorrection;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\Exceptions\Data\MissingRequiredDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;

final readonly class ReconcileProductSaleStateUseCase
{
    public function __construct(
        private ProductRepositoryInterface $productRepo,
        private SaleSettingsRepositoryInterface $saleSettingsRepo,
        private SaleStateResolver $saleState,
        private ProductFieldUpdateClientInterface $fieldUpdateClient,
        private ProductUpdateClientInterface $productUpdateClient,
        private ProductSyncService $productSync,
        private LoggerInterface $logger,
        private int $saleCategoryId,
    ) {}

    /**
     * @throws InvalidCustomFieldValueException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ResourceNotAvailableException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws MissingRequiredDataException
     */
    public function execute(IntId $productId): void
    {
        $this->logger->info('Reconciling product sale state', ['product_id' => $productId->value]);

        if ($this->localCopyAgrees($productId)) {
            $this->logger->debug('No sale state to correct', ['product_id' => $productId->value]);

            return;
        }

        $this->correctLiveProduct($productId);
    }

    /**
     * @throws InvalidCustomFieldValueException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws MissingRequiredDataException
     */
    private function localCopyAgrees(IntId $productId): bool
    {
        try {
            return $this->resolve($this->productRepo->getProduct($productId))->isEmpty();
        } catch (RecordNotFoundException) {
            $this->logger->info('Product is no longer stored, sale state left as it is', ['product_id' => $productId->value]);

            return true;
        }
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ResourceNotAvailableException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    private function correctLiveProduct(IntId $productId): void
    {
        try {
            $product = $this->productSync->refreshById($productId->value);
        } catch (ResourceNotAvailableException) {
            $this->logger->info('Product is not in ShopWired, sale state left as it is', ['product_id' => $productId->value]);

            return;
        }

        $correction = $this->resolve($product);
        if ($correction->isEmpty()) {
            $this->logger->debug('No sale state to correct after refreshing the product', ['product_id' => $productId->value]);

            return;
        }

        $this->apply($productId, $correction);
        $this->productSync->refreshById($productId->value);
        $this->logCorrection($productId, $correction);
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function resolve(Product $product): SaleStateCorrection
    {
        return $this->saleState->resolve(
            $product,
            $this->saleSettingsRepo->findByProduct(IntId::from($product->id)),
            $this->saleCategoryId,
            new DateTimeImmutable(),
        );
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ResourceNotAvailableException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    private function apply(IntId $productId, SaleStateCorrection $correction): void
    {
        if ($correction->missingSettings !== null) {
            $this->saleSettingsRepo->save($productId, $correction->missingSettings);
        }

        if ($correction->categoryIds !== null) {
            $this->fieldUpdateClient->update($productId->value, ProductFieldUpdate::categories($correction->categoryIds));
        }

        if ($correction->customFields !== []) {
            $this->productUpdateClient->updateCustomFields($productId->value, $correction->customFields);
        }

        if ($correction->hasSettingsLeft) {
            $this->saleSettingsRepo->deleteUnlessSaleStarting($productId);
        }
    }

    private function logCorrection(IntId $productId, SaleStateCorrection $correction): void
    {
        $this->logger->info('Corrected product sale state', [
            'product_id' => $productId->value,
            'category_changed' => $correction->categoryIds !== null,
            'fields_changed' => \array_keys($correction->customFields),
            'settings_added' => $correction->missingSettings !== null,
            'settings_left' => $correction->hasSettingsLeft,
        ]);
    }
}
