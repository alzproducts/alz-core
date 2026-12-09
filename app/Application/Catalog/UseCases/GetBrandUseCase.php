<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Application\Contracts\Catalog\CustomFieldRepositoryInterface;
use App\Application\Contracts\Shopwired\BrandRepositoryInterface;
use App\Domain\Catalog\Brand\Enums\BrandInclude;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldItemType;
use App\Domain\Catalog\CustomFields\Enums\FieldAccess;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Catalog\CustomFields\ValueObjects\ConfiguredFieldDefinition;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Data\MissingRequiredDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use Psr\Log\LoggerInterface;

final readonly class GetBrandUseCase
{
    private const string DESCRIPTION_2_FIELD = 'description_2';

    public function __construct(
        private BrandRepositoryInterface $brandRepository,
        private CustomFieldRepositoryInterface $customFieldRepository,
        private LoggerInterface $logger,
    ) {}

    /**
     * @param list<BrandInclude> $includes
     *
     * @throws ResourceNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws RecordNotFoundException
     * @throws InvalidCustomFieldValueException
     * @throws MissingRequiredDataException
     */
    public function execute(int $brandId, FieldAccess $access, array $includes = []): GetBrandResult
    {
        $this->logger->info('Getting brand', $this->startLogContext($brandId, $includes));

        $brand = $this->brandRepository->findBrandForApi(
            IntId::from($brandId),
            $includes,
        );

        $this->logger->info('Got brand', [
            'brand_id' => $brandId,
            'title' => $brand->title,
        ]);

        return new GetBrandResult(
            brand: $brand,
            includes: $includes,
            customFields: $brand->customFields?->visibleTo($access),
            description2Visible: $this->isDescription2Visible($access, $includes),
        );
    }

    /**
     * `description_2` is a brand custom field served as `description2` outside `custom_fields`.
     *
     * @param list<BrandInclude> $includes
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function isDescription2Visible(FieldAccess $access, array $includes): bool
    {
        if ($access === FieldAccess::Unrestricted || ! \in_array(BrandInclude::Description, $includes, true)) {
            return true;
        }

        // Every same-name definition must allow access: a field recreated in ShopWired leaves its old row behind.
        return \array_all(
            $this->customFieldRepository->findByItemType(CustomFieldItemType::Brand),
            static fn(ConfiguredFieldDefinition $definition): bool => $definition->base->name !== self::DESCRIPTION_2_FIELD
                || $access->allows($definition),
        );
    }

    /**
     * @param list<BrandInclude> $includes
     *
     * @return array<string, mixed>
     */
    private function startLogContext(int $brandId, array $includes): array
    {
        return [
            'brand_id' => $brandId,
            'includes' => \array_map(static fn(BrandInclude $i): string => $i->value, $includes),
        ];
    }
}
