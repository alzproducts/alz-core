<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Application\Contracts\Shopwired\CategoryUpdateClientInterface;
use App\Domain\Catalog\Category\ValueObjects\CategoryFieldUpdate;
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

final readonly class UpdateCategoryFieldsUseCase
{
    public function __construct(
        private CategoryUpdateClientInterface $updateClient,
        private RefreshCategoryViewUseCase $refreshCategoryView,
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
    public function execute(IntId $categoryId, array $fields): void
    {
        $this->logger->info('Updating category fields', [
            'category_id' => $categoryId->value,
            'field_names' => \array_keys($fields),
        ]);

        $this->updateClient->update($categoryId->value, ...self::buildFieldUpdates($fields));

        $this->refreshCategoryView->execute($categoryId);

        $this->logger->info('Updated category fields', [
            'category_id' => $categoryId->value,
        ]);
    }

    /**
     * @param array<string, string> $fields
     *
     * @return list<CategoryFieldUpdate>
     *
     * @throws UnsupportedFieldException
     */
    private static function buildFieldUpdates(array $fields): array
    {
        $updates = [];
        foreach ($fields as $name => $value) {
            $updates[] = match ($name) {
                'title' => CategoryFieldUpdate::title($value),
                'description' => CategoryFieldUpdate::description($value),
                'meta_title' => CategoryFieldUpdate::metaTitle($value),
                'meta_description' => CategoryFieldUpdate::metaDescription($value),
                'description2' => CategoryFieldUpdate::description2($value),
                default => throw new UnsupportedFieldException($name, 'category'),
            };
        }

        return $updates;
    }
}
