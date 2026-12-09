<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Application\Catalog\Services\CustomFieldWriteAccessService;
use App\Application\Catalog\Validators\CustomFieldSubmissionValidator;
use App\Application\Contracts\Shopwired\BrandUpdateClientInterface;
use App\Application\Contracts\Shopwired\CustomFieldValueFactoryInterface;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldItemType;
use App\Domain\Catalog\CustomFields\Enums\FieldAccess;
use App\Domain\Catalog\CustomFields\Exceptions\AdminOnlyCustomFieldWriteException;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Exceptions\ValidationFailedException;
use App\Domain\ValueObjects\IntId;
use Psr\Log\LoggerInterface;

final readonly class UpdateBrandCustomFieldsUseCase
{
    public function __construct(
        private CustomFieldValueFactoryInterface $valueFactory,
        private CustomFieldWriteAccessService $writeAccessService,
        private BrandUpdateClientInterface $brandUpdateClient,
        private LoggerInterface $logger,
    ) {}

    /**
     * @param array<string, string|int|bool|list<string>|list<int>|null> $rawFields
     *
     * @throws AdminOnlyCustomFieldWriteException When a field is hidden from the caller's role
     * @throws ValidationFailedException
     * @throws ResourceNotAvailableException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function execute(IntId $brandId, array $rawFields, FieldAccess $access): void
    {
        $this->logger->info('Updating brand custom fields', [
            'brand_id' => $brandId->value,
            'field_count' => \count($rawFields),
            'field_names' => \array_keys($rawFields),
        ]);

        $this->writeAccessService->assertWritable(CustomFieldItemType::Brand, \array_keys($rawFields), $access);

        (new CustomFieldSubmissionValidator($this->valueFactory, $rawFields))->validate()->orFail();

        $this->brandUpdateClient->updateCustomFields($brandId->value, $rawFields);

        $this->logger->info('Updated brand custom fields', [
            'brand_id' => $brandId->value,
        ]);
    }
}
