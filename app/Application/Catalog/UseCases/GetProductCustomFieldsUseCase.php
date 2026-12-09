<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Application\Catalog\CustomFieldMergerService;
use App\Application\Catalog\Services\CustomFieldStalenessRecoveryService;
use App\Application\Contracts\Catalog\CustomFieldRepositoryInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldItemType;
use App\Domain\Catalog\CustomFields\Enums\FieldAccess;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\Product\Enums\ProductInclude;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Data\MissingRequiredDataException;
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
     * @throws MissingRequiredDataException
     */
    public function execute(int $productId, FieldAccess $access, array $fieldNames = []): CustomFieldValueList
    {
        $this->logger->info('Getting product custom fields', [
            'product_id' => $productId,
            'field_filter' => $fieldNames,
        ]);

        return $this->recovery->withRecovery(function () use ($productId, $access, $fieldNames): CustomFieldValueList {
            $fields = $this->loadFields($productId, $access, $fieldNames);

            $this->logEnd($productId, $fields->count());

            return $fields;
        });
    }

    /**
     * @param list<string> $fieldNames
     *
     * @throws ResourceNotFoundException
     * @throws InvalidCustomFieldValueException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws RecordNotFoundException
     * @throws MissingRequiredDataException
     */
    private function loadFields(int $productId, FieldAccess $access, array $fieldNames): CustomFieldValueList
    {
        $product = $this->productRepository->findDetailedProductView(
            IntId::from($productId),
            [ProductInclude::CustomFields],
        );

        $definitions = $this->customFieldRepository->findByItemType(CustomFieldItemType::Product);

        return CustomFieldMergerService::mergeWithDefinitions($product->customFields, $definitions)
            ->visibleTo($access)
            ->withNamesOrAll($fieldNames);
    }

    private function logEnd(int $productId, int $fieldCount): void
    {
        $this->logger->info('Got product custom fields', [
            'product_id' => $productId,
            'field_count' => $fieldCount,
        ]);
    }
}
