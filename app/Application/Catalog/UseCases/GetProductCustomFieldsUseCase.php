<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Application\Catalog\CustomFieldMergerService;
use App\Application\Catalog\Services\CustomFieldStalenessRecoveryService;
use App\Application\Contracts\Catalog\CustomFieldRepositoryInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldItemType;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\Product\Enums\ProductInclude;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use Psr\Log\LoggerInterface;

final readonly class GetProductCustomFieldsUseCase
{
    public function __construct(
        private ProductRepositoryInterface $productRepository,
        private CustomFieldRepositoryInterface $customFieldRepository,
        private CustomFieldStalenessRecoveryService $recovery,
        private LoggerInterface $logger,
    ) {}

    /**
     * @param list<string> $fieldNames
     *
     * @throws ResourceNotFoundException
     * @throws InvalidCustomFieldValueException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws RecordNotFoundException
     */
    public function execute(int $productId, array $fieldNames = []): CustomFieldValueList
    {
        return $this->recovery->withRecovery(function () use ($productId, $fieldNames): CustomFieldValueList {
            $this->logStart($productId, $fieldNames);

            $product = $this->productRepository->findDetailedProductView(
                IntId::from($productId),
                [ProductInclude::CustomFields],
            );

            $definitions = $this->customFieldRepository->findByItemType(CustomFieldItemType::Product);
            $fields = CustomFieldMergerService::mergeWithDefinitions($product->customFields, $definitions)
                ->withNamesOrAll($fieldNames);

            $this->logEnd($productId, $fields->count());

            return $fields;
        });
    }

    /**
     * @param list<string> $fieldNames
     */
    private function logStart(int $productId, array $fieldNames): void
    {
        $this->logger->info('Getting product custom fields', [
            'product_id' => $productId,
            'field_filter' => $fieldNames,
        ]);
    }

    private function logEnd(int $productId, int $fieldCount): void
    {
        $this->logger->info('Got product custom fields', [
            'product_id' => $productId,
            'field_count' => $fieldCount,
        ]);
    }
}
