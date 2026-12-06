<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Factories;

use App\Application\Contracts\Shopwired\FilterGroupRepositoryInterface;
use App\Domain\Catalog\Filters\ValueObjects\ProductFilter;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Infrastructure\Shopwired\Filters\FilterGroupRegistry;
use App\Infrastructure\Shopwired\Filters\UnknownFilterGroupReporter;

final class ProductFilterFactory
{
    private ?FilterGroupRegistry $registry = null;

    public function __construct(
        private readonly FilterGroupRepositoryInterface $filterGroupRepository,
        private readonly UnknownFilterGroupReporter $reporter,
    ) {}

    /**
     * @param array<int|string, list<string>> $rawFilters
     *
     * @return list<ProductFilter>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function fromRawFilters(array $rawFilters): array
    {
        if ($rawFilters === []) {
            return [];
        }

        $result = [];

        foreach ($rawFilters as $optionNo => $values) {
            $optionNoInt = (int) $optionNo;

            $definition = $this->registry()->findByOptionNo($optionNoInt);

            if ($definition === null) {
                $this->reporter->record($optionNoInt);

                continue;
            }

            $result[] = new ProductFilter($definition, $values);
        }

        return $result;
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function registry(): FilterGroupRegistry
    {
        if ($this->registry === null) {
            $definitions = $this->filterGroupRepository->findAll();
            $this->registry = FilterGroupRegistry::fromDefinitions($definitions);
        }

        return $this->registry;
    }
}
