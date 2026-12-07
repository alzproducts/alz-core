<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Application\Contracts\Shopwired\BrandRepositoryInterface;
use App\Domain\Catalog\Brand\Enums\BrandInclude;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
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
    public function __construct(
        private BrandRepositoryInterface $brandRepository,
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
    public function execute(int $brandId, array $includes = []): GetBrandResult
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
