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

        $liveCategoryIds = $this->productClient->getProductById($productId->value)->categoryIds;
        $fieldUpdates = self::buildFieldUpdates($liveCategoryIds, $this->saleCategoryId);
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
     * @param list<int> $liveCategoryIds
     *
     * @return list<ProductFieldUpdate>
     */
    private static function buildFieldUpdates(array $liveCategoryIds, int $saleCategoryId): array
    {
        if (\in_array($saleCategoryId, $liveCategoryIds, true)) {
            return [];
        }

        return [ProductFieldUpdate::categories([...$liveCategoryIds, $saleCategoryId])];
    }
}
