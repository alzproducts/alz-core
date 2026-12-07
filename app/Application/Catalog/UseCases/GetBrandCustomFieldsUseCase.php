<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Application\Catalog\CustomFieldMergerService;
use App\Application\Catalog\Services\CustomFieldStalenessRecoveryService;
use App\Application\Contracts\Catalog\CustomFieldRepositoryInterface;
use App\Application\Contracts\Shopwired\BrandRepositoryInterface;
use App\Domain\Catalog\Brand\Enums\BrandInclude;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldItemType;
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

final readonly class GetBrandCustomFieldsUseCase
{
    public function __construct(
        private BrandRepositoryInterface $brandRepository,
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
    public function execute(int $brandId, array $fieldNames = []): CustomFieldValueList
    {
        $this->logger->info('Getting brand custom fields', ['brand_id' => $brandId, 'field_filter' => $fieldNames]);

        return $this->recovery->withRecovery(function () use ($brandId, $fieldNames): CustomFieldValueList {
            $fields = $this->loadFields($brandId, $fieldNames);

            $this->logEnd($brandId, $fields->count());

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
    private function loadFields(int $brandId, array $fieldNames): CustomFieldValueList
    {
        $brand = $this->brandRepository->findBrandForApi(
            IntId::from($brandId),
            [BrandInclude::CustomFields],
        );

        $definitions = $this->customFieldRepository->findByItemType(CustomFieldItemType::Brand);

        return CustomFieldMergerService::mergeWithDefinitions(
            $brand->customFields ?? CustomFieldValueList::empty(),
            $definitions,
        )->withNamesOrAll($fieldNames);
    }

    private function logEnd(int $brandId, int $fieldCount): void
    {
        $this->logger->info('Got brand custom fields', [
            'brand_id' => $brandId,
            'field_count' => $fieldCount,
        ]);
    }
}
