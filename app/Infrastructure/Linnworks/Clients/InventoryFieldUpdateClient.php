<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Clients;

use App\Application\Contracts\Linnworks\InventoryClientInterface;
use App\Application\Contracts\Linnworks\InventoryFieldUpdateClientInterface;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Inventory\Enums\InventoryUpdatableField;
use App\Domain\Inventory\Enums\LinnworksInventoryField;
use App\Domain\Inventory\ValueObjects\InventoryFieldUpdate;
use App\Domain\ValueObjects\Guid;
use App\Infrastructure\Linnworks\Contracts\LinnworksTransportInterface;
use App\Infrastructure\Linnworks\Enums\LinnworksLocation;

final readonly class InventoryFieldUpdateClient implements InventoryFieldUpdateClientInterface
{
    public function __construct(
        private LinnworksTransportInterface $transport,
        private InventoryClientInterface $inventoryClient,
    ) {}

    /**
     * {@inheritDoc}
     *
     * @throws ResourceNotFoundException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    public function updateFields(Sku|Guid $identifier, ?Guid $locationId = null, InventoryFieldUpdate ...$updates): void
    {
        if ($updates === []) {
            return;
        }

        $stockItemId = $this->inventoryClient->resolveStockItemId($identifier);
        $resolvedLocationId = $locationId !== null ? $locationId->value : LinnworksLocation::Default->value;

        foreach ($updates as $update) {
            $params = [
                'inventoryItemId' => $stockItemId->value,
                'fieldName' => self::mapField($update->field)->value,
                'fieldValue' => $update->value,
            ];

            if (self::isLocationScoped($update->field)) {
                $this->transport->postFormParams(
                    endpoint: '/api/Inventory/UpdateInventoryItemLocationField',
                    params: [...$params, 'locationId' => $resolvedLocationId],
                );

                continue;
            }

            $this->transport->postFormParams(
                endpoint: '/api/Inventory/UpdateInventoryItemField',
                params: $params,
            );
        }
    }

    private static function isLocationScoped(InventoryUpdatableField $field): bool
    {
        return match ($field) {
            InventoryUpdatableField::MinimumLevel,
            InventoryUpdatableField::JIT,
            InventoryUpdatableField::BinRack => true,
            InventoryUpdatableField::Category,
            InventoryUpdatableField::RetailPrice,
            InventoryUpdatableField::PurchasePrice,
            InventoryUpdatableField::Barcode,
            InventoryUpdatableField::Weight,
            InventoryUpdatableField::Title => false,
        };
    }

    private static function mapField(InventoryUpdatableField $field): LinnworksInventoryField
    {
        return match ($field) {
            InventoryUpdatableField::Category => LinnworksInventoryField::Category,
            InventoryUpdatableField::MinimumLevel => LinnworksInventoryField::MinimumLevel,
            InventoryUpdatableField::JIT => LinnworksInventoryField::JIT,
            InventoryUpdatableField::RetailPrice => LinnworksInventoryField::RetailPrice,
            InventoryUpdatableField::PurchasePrice => LinnworksInventoryField::PurchasePrice,
            InventoryUpdatableField::BinRack => LinnworksInventoryField::BinRack,
            InventoryUpdatableField::Barcode => LinnworksInventoryField::Barcode,
            InventoryUpdatableField::Weight => LinnworksInventoryField::Weight,
            InventoryUpdatableField::Title => LinnworksInventoryField::Title,
        };
    }
}
