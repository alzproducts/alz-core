<?php

declare(strict_types=1);

namespace App\Application\Shopwired\SaleManagement\UseCases;

use App\Application\Contracts\Shopwired\ProductFieldUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Contracts\Shopwired\ProductUpdateClientInterface;
use App\Application\Contracts\Shopwired\SaleSettingsRepositoryInterface;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Catalog\Product\Enums\SaleCustomField;
use App\Domain\Catalog\Product\ValueObjects\ProductFieldUpdate;
use App\Domain\Catalog\Product\ValueObjects\ProductView;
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

final readonly class RemoveProductFromSaleUseCase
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
     * @throws ResourceNotFoundException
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
        $this->logger->info('Removing product from sale', ['product_id' => $productId->value]);

        $view = $this->productRepo->findDetailedProductView($productId);
        $fieldUpdates = self::buildRemovalFieldUpdates($view, $this->saleCategoryId);

        if ($fieldUpdates !== []) {
            $this->fieldUpdateClient->update($productId->value, ...$fieldUpdates);
        }

        $this->productUpdateClient->updateCustomFields($productId->value, SaleCustomField::emptyValues());

        $this->saleSettingsRepo->delete($productId);
    }

    /**
     * @return list<ProductFieldUpdate>
     */
    private static function buildRemovalFieldUpdates(ProductView $view, int $saleCategoryId): array
    {
        $saleCategory = IntId::from($saleCategoryId);
        if (! $view->isInCategory($saleCategory)) {
            return [];
        }

        $filteredCategories = \array_values(\array_filter(
            \array_map(static fn(IntId $id): int => $id->value, $view->categoryIds),
            static fn(int $id): bool => $id !== $saleCategoryId,
        ));

        return [ProductFieldUpdate::categories($filteredCategories)];
    }
}
