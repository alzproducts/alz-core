<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Application\Contracts\Shopwired\BrandUpdateClientInterface;
use App\Domain\Catalog\Brand\ValueObjects\BrandFieldUpdate;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Exceptions\UnsupportedFieldException;
use App\Domain\ValueObjects\IntId;
use Psr\Log\LoggerInterface;

final readonly class UpdateBrandFieldsUseCase
{
    public function __construct(
        private BrandUpdateClientInterface $updateClient,
        private RefreshBrandViewUseCase $refreshBrandView,
        private LoggerInterface $logger,
    ) {}

    /**
     * @param array<string, string> $fields
     *
     * @throws ResourceNotAvailableException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function execute(IntId $brandId, array $fields): void
    {
        $this->logger->info('Updating brand fields', [
            'brand_id' => $brandId->value,
            'field_names' => \array_keys($fields),
        ]);

        $this->updateClient->update($brandId->value, ...self::buildFieldUpdates($fields));

        $this->refreshBrandView->execute($brandId);

        $this->logger->info('Updated brand fields', [
            'brand_id' => $brandId->value,
        ]);
    }

    /**
     * @param array<string, string> $fields
     *
     * @return list<BrandFieldUpdate>
     *
     * @throws UnsupportedFieldException
     */
    private static function buildFieldUpdates(array $fields): array
    {
        $updates = [];
        foreach ($fields as $name => $value) {
            $updates[] = match ($name) {
                'title' => BrandFieldUpdate::title($value),
                'description' => BrandFieldUpdate::description($value),
                'meta_title' => BrandFieldUpdate::metaTitle($value),
                'meta_description' => BrandFieldUpdate::metaDescription($value),
                default => throw new UnsupportedFieldException($name, 'brand'),
            };
        }

        return $updates;
    }
}
