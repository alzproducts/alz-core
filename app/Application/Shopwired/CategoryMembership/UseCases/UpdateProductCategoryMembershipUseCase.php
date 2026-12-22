<?php

declare(strict_types=1);

namespace App\Application\Shopwired\CategoryMembership\UseCases;

use App\Application\Contracts\Shopwired\ProductFieldUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Catalog\Product\ValueObjects\ProductFieldUpdate;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Data\MissingRequiredDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use Psr\Log\LoggerInterface;

final readonly class UpdateProductCategoryMembershipUseCase
{
    public function __construct(
        private ProductRepositoryInterface $productRepo,
        private ProductFieldUpdateClientInterface $fieldUpdateClient,
        private LoggerInterface $logger,
    ) {}

    /**
     * @param  list<IntId>  $addCategoryIds
     * @param  list<IntId>  $removeCategoryIds
     *
     * @throws ResourceNotFoundException
     * @throws InvalidCustomFieldValueException
     * @throws ResourceNotAvailableException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws RecordNotFoundException
     * @throws MissingRequiredDataException
     */
    public function execute(IntId $productId, array $addCategoryIds, array $removeCategoryIds): void
    {
        $this->logger->info('Updating product category membership', $this->startLogContext($productId, $addCategoryIds, $removeCategoryIds));

        $view = $this->productRepo->findDetailedProductView($productId);
        $currentInts = \array_map(static fn(IntId $id): int => $id->value, $view->categoryIds);
        $addInts = \array_map(static fn(IntId $id): int => $id->value, $addCategoryIds);
        $removeInts = \array_map(static fn(IntId $id): int => $id->value, $removeCategoryIds);

        $effectiveAdds = \array_values(\array_diff($addInts, $currentInts));
        $effectiveRemoves = \array_values(\array_intersect($removeInts, $currentInts));

        if ($effectiveAdds === [] && $effectiveRemoves === []) {
            $this->logNoOp($productId, $addInts, $removeInts);

            return;
        }

        $this->applyUpdate($productId, $currentInts, $effectiveAdds, $effectiveRemoves);
    }

    /**
     * @param  list<IntId>  $addCategoryIds
     * @param  list<IntId>  $removeCategoryIds
     *
     * @return array{product_id: int, add_count: int, remove_count: int}
     */
    private function startLogContext(IntId $productId, array $addCategoryIds, array $removeCategoryIds): array
    {
        return [
            'product_id' => $productId->value,
            'add_count' => \count($addCategoryIds),
            'remove_count' => \count($removeCategoryIds),
        ];
    }

    /**
     * @param  list<int>  $requestedAdds
     * @param  list<int>  $requestedRemoves
     */
    private function logNoOp(IntId $productId, array $requestedAdds, array $requestedRemoves): void
    {
        $this->logger->info('UpdateProductCategoryMembership: no-op — live state already matches', [
            'product_id' => $productId->value,
            'requested_adds' => $requestedAdds,
            'requested_removes' => $requestedRemoves,
        ]);
    }

    /**
     * @param  list<int>  $currentCategoryIds
     * @param  list<int>  $effectiveAdds
     * @param  list<int>  $effectiveRemoves
     *
     * @throws InvalidCustomFieldValueException
     * @throws ResourceNotAvailableException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    private function applyUpdate(
        IntId $productId,
        array $currentCategoryIds,
        array $effectiveAdds,
        array $effectiveRemoves,
    ): void {
        $newCategoryIds = self::buildNewCategoryIds($currentCategoryIds, $effectiveAdds, $effectiveRemoves);
        $this->fieldUpdateClient->update($productId->value, ProductFieldUpdate::categories($newCategoryIds));

        $this->logger->info('UpdateProductCategoryMembership: updated', [
            'product_id' => $productId->value,
            'added' => $effectiveAdds,
            'removed' => $effectiveRemoves,
        ]);
    }

    /**
     * @param  list<int>  $current
     * @param  list<int>  $adds
     * @param  list<int>  $removes
     *
     * @return list<int>
     */
    private static function buildNewCategoryIds(array $current, array $adds, array $removes): array
    {
        $filtered = \array_filter(
            $current,
            static fn(int $id): bool => ! \in_array($id, $removes, true),
        );

        return \array_values(\array_unique([...$filtered, ...$adds]));
    }
}
