<?php

declare(strict_types=1);

namespace App\Application\Contracts\Shopwired;

use App\Application\Catalog\Queries\CategoryListQueryParams;
use App\Application\Contracts\RepositoryWriteInterface;
use App\Domain\Catalog\Category\Enums\CategoryInclude;
use App\Domain\Catalog\Category\ValueObjects\Category;
use App\Domain\Catalog\Category\ValueObjects\CategoryView;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\Data\MissingRequiredDataException;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\PaginatedList;

/**
 * @extends RepositoryWriteInterface<Category>
 */
interface CategoryRepositoryInterface extends RepositoryWriteInterface
{
    /**
     * @param list<string> $presentEmbeds
     *
     * @throws DatabaseExceptionInterface
     */
    public function saveFromWebhook(Category $category, array $presentEmbeds = []): void;

    /**
     * @throws RecordNotFoundException
     * @throws DatabaseExceptionInterface
     */
    public function deleteByExternalId(IntId $externalId): void;

    /**
     * @return PaginatedList<CategoryView>
     *
     * @throws DatabaseExceptionInterface
     * @throws InvalidCustomFieldValueException
     * @throws MissingRequiredDataException
     */
    public function paginate(int $perPage, int $page, CategoryListQueryParams $params = new CategoryListQueryParams()): PaginatedList;

    /**
     * @param list<CategoryInclude> $includes
     *
     * @throws RecordNotFoundException
     * @throws DatabaseExceptionInterface
     * @throws InvalidCustomFieldValueException
     * @throws MissingRequiredDataException
     */
    public function findCategoryForApi(IntId $categoryId, array $includes = []): CategoryView;
}
