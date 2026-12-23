<?php

declare(strict_types=1);

namespace App\Application\Shopwired\SaleManagement\UseCases;

use App\Application\Contracts\Shopwired\ProductClientInterface;
use App\Application\Contracts\Shopwired\ProductFieldUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductUpdateClientInterface;
use App\Application\Contracts\Shopwired\SaleSettingsRepositoryInterface;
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

        $liveCategoryIds = $this->productClient->getProductById($productId->value)->categoryIds;
        $fieldUpdates = self::buildRemovalFieldUpdates($liveCategoryIds, $this->saleCategoryId);

        if ($fieldUpdates !== []) {
            $this->fieldUpdateClient->update($productId->value, ...$fieldUpdates);
        }

        $this->productUpdateClient->updateCustomFields($productId->value, SaleCustomField::emptyValues());

        $this->saleSettingsRepo->delete($productId);
    }

    /**
     * @param list<int> $liveCategoryIds
     *
     * @return list<ProductFieldUpdate>
     */
    private static function buildRemovalFieldUpdates(array $liveCategoryIds, int $saleCategoryId): array
    {
        if (! \in_array($saleCategoryId, $liveCategoryIds, true)) {
            return [];
        }

        $filteredCategories = \array_values(\array_filter(
            $liveCategoryIds,
            static fn(int $id): bool => $id !== $saleCategoryId,
        ));

        return [ProductFieldUpdate::categories($filteredCategories)];
    }
}
