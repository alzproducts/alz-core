<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Application\Catalog\Queries\CategoryListQueryParams;
use App\Application\Contracts\Shopwired\CategoryRepositoryInterface;
use App\Domain\Catalog\Category\Enums\CategoryInclude;
use App\Domain\Catalog\Category\ValueObjects\CategoryView;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Data\MissingRequiredDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\PaginatedList;
use Psr\Log\LoggerInterface;

final readonly class ListCategoriesUseCase
{
    public function __construct(
        private CategoryRepositoryInterface $categoryRepository,
        private LoggerInterface $logger,
    ) {}

    /**
     * @return PaginatedList<CategoryView>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidCustomFieldValueException
     * @throws MissingRequiredDataException
     */
    public function execute(int $perPage, int $page, CategoryListQueryParams $params = new CategoryListQueryParams()): PaginatedList
    {
        $this->logger->info('Listing categories', [
            'page' => $page,
            'per_page' => $perPage,
            'includes' => \array_map(static fn(CategoryInclude $i): string => $i->value, $params->includes),
            'include_inactive' => $params->includeInactive,
            'is_main_category' => $params->isMainCategory,
        ]);

        $result = $this->categoryRepository->paginate($perPage, $page, $params);

        $this->logger->info('Listed categories', [
            'total' => $result->total,
            'returned' => \count($result->items),
        ]);

        return $result;
    }
}
