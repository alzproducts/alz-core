<?php

declare(strict_types=1);

namespace App\Application\Shopwired\SaleManagement\UseCases;

use App\Application\Contracts\Shopwired\ProductFieldUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Contracts\Shopwired\ProductUpdateClientInterface;
use App\Application\Contracts\Shopwired\SaleSettingsRepositoryInterface;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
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
        private ProductRepositoryInterface $productRepo,
        private ProductFieldUpdateClientInterface $fieldUpdateClient,
        private ProductUpdateClientInterface $productUpdateClient,
        private SaleSettingsRepositoryInterface $saleSettingsRepo,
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

        $view = $this->productRepo->findDetailedProductView($productId);
        $saleSettings = $this->saleSettingsRepo->findByProduct($productId);

        $fieldUpdates = self::buildFieldUpdates($view, $this->saleCategoryId);
        if ($fieldUpdates !== []) {
            $this->fieldUpdateClient->update($productId->value, ...$fieldUpdates);
        }

        $this->productUpdateClient->updateCustomFields(
            $productId->value,
            SaleSettings::toCustomFieldsArray($saleSettings, new DateTimeImmutable()),
        );

        if ($saleSettings === null) {
            throw new SaleAppliedWithoutSettingsException($productId->value);
        }
    }

    /**
     * @return list<ProductFieldUpdate>
     */
    private static function buildFieldUpdates(ProductView $view, int $saleCategoryId): array
    {
        $saleCategory = IntId::from($saleCategoryId);
        if ($view->isInCategory($saleCategory)) {
            return [];
        }

        $currentCategoryIds = \array_map(static fn(IntId $id): int => $id->value, $view->categoryIds);

        return [ProductFieldUpdate::categories([...$currentCategoryIds, $saleCategoryId])];
    }
}
