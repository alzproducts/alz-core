<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Application\Catalog\CustomFieldMergerService;
use App\Application\Catalog\Services\CustomFieldStalenessRecoveryService;
use App\Application\Contracts\Catalog\CustomFieldRepositoryInterface;
use App\Application\Contracts\Shopwired\CategoryRepositoryInterface;
use App\Domain\Catalog\Category\Enums\CategoryInclude;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldItemType;
use App\Domain\Catalog\CustomFields\Enums\FieldAccess;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Data\MissingRequiredDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use Psr\Log\LoggerInterface;

final readonly class GetCategoryCustomFieldsUseCase
{
    public function __construct(
        private CategoryRepositoryInterface $categoryRepository,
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
    public function execute(int $categoryId, FieldAccess $access, array $fieldNames = []): CustomFieldValueList
    {
        $this->logger->info('Getting category custom fields', [
            'category_id' => $categoryId,
            'field_filter' => $fieldNames,
        ]);

        return $this->recovery->withRecovery(function () use ($categoryId, $access, $fieldNames): CustomFieldValueList {
            $fields = $this->loadFields($categoryId, $access, $fieldNames);

            $this->logEnd($categoryId, $fields->count());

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
    private function loadFields(int $categoryId, FieldAccess $access, array $fieldNames): CustomFieldValueList
    {
        $category = $this->categoryRepository->findCategoryForApi(
            IntId::from($categoryId),
            [CategoryInclude::CustomFields],
        );

        $definitions = $this->customFieldRepository->findByItemType(CustomFieldItemType::Category);

        return CustomFieldMergerService::mergeWithDefinitions(
            $category->customFields ?? CustomFieldValueList::empty(),
            $definitions,
        )
            ->visibleTo($access)
            ->withNamesOrAll($fieldNames);
    }

    private function logEnd(int $categoryId, int $fieldCount): void
    {
        $this->logger->info('Got category custom fields', [
            'category_id' => $categoryId,
            'field_count' => $fieldCount,
        ]);
    }
}
