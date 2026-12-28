<?php

declare(strict_types=1);

namespace App\Application\Shopwired\SaleManagement\UseCases;

use App\Application\Contracts\Shopwired\ProductClientInterface;
use App\Application\Contracts\Shopwired\ProductFieldUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductUpdateClientInterface;
use App\Application\Contracts\Shopwired\SaleSettingsRepositoryInterface;
use App\Application\Shopwired\Services\ProductSyncService;
use App\Domain\Catalog\Product\Enums\SaleCustomField;
use App\Domain\Catalog\Product\ValueObjects\ProductFieldUpdate;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use Psr\Log\LoggerInterface;

final readonly class RemoveProductFromSaleUseCase
{
    public function __construct(
        private ProductClientInterface $productClient,
        private ProductFieldUpdateClientInterface $fieldUpdateClient,
        private ProductUpdateClientInterface $productUpdateClient,
        private SaleSettingsRepositoryInterface $saleSettingsRepo,
        private ProductSyncService $productSync,
        private int $saleCategoryId,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws DuplicateRecordException
     * @throws DatabaseOperationFailedException
     * @throws ResourceNotAvailableException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function execute(IntId $productId): void
    {
        $this->logger->info('Removing product from sale', ['product_id' => $productId->value]);

        $categoryChanged = $this->removeSaleCategory($productId);

        $this->productUpdateClient->updateCustomFields($productId->value, SaleCustomField::emptyValues());

        $this->saleSettingsRepo->deleteUnlessSaleStarting($productId);

        $this->productSync->refreshById($productId->value);

        $this->logger->info('Removed product from sale', [
            'product_id' => $productId->value,
            'category_changed' => $categoryChanged,
        ]);
    }

    /**
     * @throws ResourceNotAvailableException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    private function removeSaleCategory(IntId $productId): bool
    {
        $liveCategoryIds = $this->productClient->getProductById($productId->value)->categoryIds;
        if (! \in_array($this->saleCategoryId, $liveCategoryIds, true)) {
            return false;
        }

        $this->fieldUpdateClient->update(
            $productId->value,
            ProductFieldUpdate::categories(\array_values(\array_diff($liveCategoryIds, [$this->saleCategoryId]))),
        );

        return true;
    }
}
