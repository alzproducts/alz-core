<?php

declare(strict_types=1);

namespace App\Application\Linnworks\Resolvers;

use App\Application\Contracts\Linnworks\InventoryClientInterface;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Inventory\ValueObjects\Supplier;
use App\Domain\ValueObjects\Guid;

final readonly class SupplierGuidResolver
{
    public function __construct(
        private InventoryClientInterface $inventoryClient,
    ) {}

    /**
     * @throws ResourceNotFoundException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     */
    public function resolve(string $supplierName): Guid
    {
        $suppliers = $this->inventoryClient->getSuppliers();

        $supplier = \array_find(
            $suppliers,
            static fn(Supplier $s): bool => $s->supplierName === $supplierName,
        );

        if ($supplier === null) {
            throw new ResourceNotFoundException(
                serviceName: 'Linnworks',
                resourceType: 'supplier',
                resourceId: $supplierName,
            );
        }

        return new Guid($supplier->pkSupplierId);
    }
}
