<?php

declare(strict_types=1);

namespace App\Application\Contracts\Catalog;

use App\Application\Catalog\Results\ProductListFragmentDTO;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;

interface ProductListFragmentStoreInterface
{
    /**
     * @param list<ProductListFragmentDTO> $fragments
     */
    public function storeMany(array $fragments): void;

    /**
     * @return list<ProductListFragmentDTO>
     *
     * @throws DatabaseExceptionInterface
     */
    public function sample(int $limit): array;

    /**
     * @param list<array{productId: string, shape: string}> $keys
     *
     * @throws DatabaseExceptionInterface
     */
    public function deleteMany(array $keys): void;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function deleteOrphans(): int;
}
