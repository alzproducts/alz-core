<?php

declare(strict_types=1);

namespace App\Application\Shopwired\SaleManagement\UseCases;

use App\Application\Contracts\Shopwired\ProductClientInterface;
use App\Application\Contracts\Shopwired\ProductFieldUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductUpdateClientInterface;
use App\Application\Contracts\Shopwired\SaleSettingsRepositoryInterface;
use App\Domain\Catalog\Product\Exceptions\SaleAppliedWithoutSettingsException;
use App\Domain\Catalog\Product\ValueObjects\ProductFieldUpdate;
use App\Domain\Catalog\Product\ValueObjects\SaleSettings;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;

final readonly class AddProductToSaleUseCase
{
    public function __construct(
        private ProductClientInterface $productClient,
        private ProductFieldUpdateClientInterface $fieldUpdateClient,
        private ProductUpdateClientInterface $productUpdateClient,
        private SaleSettingsRepositoryInterface $saleSettingsRepo,
        private int $saleCategoryId,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws SaleAppliedWithoutSettingsException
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
        $this->logger->info('Adding product to sale', ['product_id' => $productId->value]);

        $saleSettings = $this->saleSettingsRepo->findByProduct($productId);
        $categoryChanged = $this->addSaleCategory($productId);

        $this->productUpdateClient->updateCustomFields(
            $productId->value,
            SaleSettings::toCustomFieldsArray($saleSettings, new DateTimeImmutable()),
        );

        $this->logger->info('Added product to sale', [
            'product_id' => $productId->value,
            'category_changed' => $categoryChanged,
        ]);

        if ($saleSettings === null) {
            throw new SaleAppliedWithoutSettingsException($productId->value);
        }
    }

    /**
     * @throws ResourceNotAvailableException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    private function addSaleCategory(IntId $productId): bool
    {
        $liveCategoryIds = $this->productClient->getProductById($productId->value)->categoryIds;
        if (\in_array($this->saleCategoryId, $liveCategoryIds, true)) {
            return false;
        }

        $this->fieldUpdateClient->update(
            $productId->value,
            ProductFieldUpdate::categories([...$liveCategoryIds, $this->saleCategoryId]),
        );

        return true;
    }
}
