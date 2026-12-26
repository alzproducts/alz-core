<?php

declare(strict_types=1);

namespace App\Application\Shopwired\SaleManagement\UseCases;

use App\Application\Contracts\Shopwired\ProductClientInterface;
use App\Application\Contracts\Shopwired\ProductFieldUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Contracts\Shopwired\ProductUpdateClientInterface;
use App\Application\Contracts\Shopwired\SaleSettingsRepositoryInterface;
use App\Application\Shopwired\Services\ProductSyncService;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Catalog\Product\Enums\ProductInclude;
use App\Domain\Catalog\Product\Enums\SaleCustomField;
use App\Domain\Catalog\Product\Exceptions\SaleAppliedWithoutSettingsException;
use App\Domain\Catalog\Product\ValueObjects\ProductFieldUpdate;
use App\Domain\Catalog\Product\ValueObjects\ProductView;
use App\Domain\Catalog\Product\ValueObjects\SaleSettings;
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

final readonly class AddProductToSaleUseCase
{
    public function __construct(
        private ProductClientInterface $productClient,
        private ProductRepositoryInterface $productRepo,
        private ProductFieldUpdateClientInterface $fieldUpdateClient,
        private ProductUpdateClientInterface $productUpdateClient,
        private SaleSettingsRepositoryInterface $saleSettingsRepo,
        private ProductSyncService $productSync,
        private int $saleCategoryId,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws SaleAppliedWithoutSettingsException
     * @throws DuplicateRecordException
     * @throws InvalidCustomFieldValueException
     * @throws DatabaseOperationFailedException
     * @throws RecordNotFoundException
     * @throws ResourceNotAvailableException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws MissingRequiredDataException
     */
    public function execute(IntId $productId): void
    {
        $this->logger->info('Adding product to sale', ['product_id' => $productId->value]);

        $view = $this->productRepo->findDetailedProductView($productId, [ProductInclude::CustomFields]);
        $saleSettings = $this->saleSettingsRepo->findByProduct($productId);

        $categoryChanged = $this->applySale($view, $saleSettings);

        $this->productSync->refreshById($productId->value);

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
    private function applySale(ProductView $view, ?SaleSettings $saleSettings): bool
    {
        $categoryChanged = $this->addSaleCategory($view->id);

        $this->productUpdateClient->updateCustomFields(
            $view->id->value,
            self::buildSaleFields($view, $saleSettings),
        );

        return $categoryChanged;
    }

    /**
     * @return array<string, string|int>
     */
    private static function buildSaleFields(ProductView $view, ?SaleSettings $saleSettings): array
    {
        $fields = SaleSettings::toCustomFieldsArray($saleSettings, new DateTimeImmutable());
        $currentStartDate = SaleSettings::realDate($view->customFields->dateTimeByName(SaleCustomField::DateStart->value));

        return $saleSettings?->saleStartDate === null && $currentStartDate !== null
            ? \array_diff_key($fields, [SaleCustomField::DateStart->value => true])
            : $fields;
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
