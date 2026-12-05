<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Responses;

use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Linnworks\ValueObjects\LinnworksOrderExtendedProperty;
use App\Domain\ValueObjects\Guid;
use App\Infrastructure\Contracts\DomainConvertibleInterface;
use App\Infrastructure\Linnworks\Support\LinnworksDateParser;
use App\Infrastructure\Linnworks\Support\PascalCaseMapper;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;

#[MapInputName(PascalCaseMapper::class)]
final class OrderExtendedPropertyResponse extends Data implements DomainConvertibleInterface
{
    public function __construct(
        public readonly string $rowId,
        #[MapInputName('Name')]
        public readonly string $propertyName,
        #[MapInputName('Value')]
        public readonly string $propertyValue,
        #[MapInputName('Type')]
        public readonly string $propertyType,
        public readonly ?string $createDate,
        public readonly ?string $lastUpdate,
        public readonly string $updatedBy,
    ) {}

    /**
     * @throws InvalidApiResponseException
     */
    public function toDomain(): LinnworksOrderExtendedProperty
    {
        return new LinnworksOrderExtendedProperty(
            rowId: new Guid($this->rowId),
            name: $this->propertyName,
            value: $this->propertyValue,
            type: $this->propertyType,
            createDate: LinnworksDateParser::parse($this->createDate),
            lastUpdate: LinnworksDateParser::parse($this->lastUpdate),
            updatedBy: $this->updatedBy,
        );
    }
}
