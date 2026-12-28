<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Application\Contracts\Shopwired\ProductFieldUpdateClientInterface;
use App\Application\Shopwired\Services\ProductSyncService;
use App\Domain\Catalog\Product\ValueObjects\ProductFieldUpdate;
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
use Webmozart\Assert\Assert;

final readonly class UpdateProductFieldsUseCase
{
    public function __construct(
        private ProductFieldUpdateClientInterface $fieldUpdateClient,
        private ProductSyncService $productSync,
        private LoggerInterface $logger,
    ) {}

    /**
     * @param array<string, mixed> $fields
     *
     * @throws ResourceNotAvailableException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function execute(IntId $productId, array $fields): void
    {
        $this->logger->info('Updating product fields', [
            'product_id' => $productId->value,
            'field_names' => \array_keys($fields),
        ]);

        $updates = self::mapFieldUpdates($fields);
        $this->fieldUpdateClient->update($productId->value, ...$updates);

        $this->productSync->refreshById($productId->value);

        $this->logger->info('Updated product fields', [
            'product_id' => $productId->value,
        ]);
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @return list<ProductFieldUpdate>
     */
    private static function mapFieldUpdates(array $fields): array
    {
        $updates = [];

        foreach ($fields as $name => $value) {
            $updates[] = match ($name) {
                'title',
                'description',
                'meta_title',
                'meta_description' => self::mapStringField($name, $value),
                'categories' => self::mapCategoriesField($value),
                'sort_order' => self::mapSortOrderField($value),
                default => throw new UnsupportedFieldException($name, 'product'),
            };
        }

        return $updates;
    }

    private static function mapStringField(string $name, mixed $value): ProductFieldUpdate
    {
        Assert::string($value);

        return match ($name) {
            'title' => ProductFieldUpdate::title($value),
            'description' => ProductFieldUpdate::description($value),
            'meta_title' => ProductFieldUpdate::metaTitle($value),
            'meta_description' => ProductFieldUpdate::metaDescription($value),
            default => throw new UnsupportedFieldException($name, 'product'),
        };
    }

    private static function mapCategoriesField(mixed $value): ProductFieldUpdate
    {
        Assert::isArray($value);

        /** @var list<int> $value */
        return ProductFieldUpdate::categories($value);
    }

    private static function mapSortOrderField(mixed $value): ProductFieldUpdate
    {
        Assert::integer($value);

        return ProductFieldUpdate::sortOrder($value);
    }
}
