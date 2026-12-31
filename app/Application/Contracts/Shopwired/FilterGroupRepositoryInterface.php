<?php

declare(strict_types=1);

namespace App\Application\Contracts\Shopwired;

use App\Application\Contracts\RepositoryWriteInterface;
use App\Domain\Catalog\Filters\ValueObjects\FilterGroupDefinition;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\ValueObjects\PaginatedList;

/**
 * @extends RepositoryWriteInterface<FilterGroupDefinition>
 */
interface FilterGroupRepositoryInterface extends RepositoryWriteInterface
{
    /**
     * @throws DatabaseExceptionInterface
     * @throws ResourceNotFoundException
     * @throws RecordNotFoundException
     */
    public function getByOptionNo(int $optionNo): FilterGroupDefinition;

    /**
     * @return list<FilterGroupDefinition>
     *
     * @throws DatabaseExceptionInterface
     */
    public function findAll(): array;

    /**
     * @return PaginatedList<FilterGroupDefinition>
     *
     * @throws DatabaseExceptionInterface
     */
    public function paginate(int $perPage, int $page): PaginatedList;
}
