<?php

declare(strict_types=1);

namespace App\Presentation\Http\Shopwired\DTOs;

use App\Domain\Catalog\Product\Enums\SaleRemovalReason;
use App\Domain\Catalog\Product\ValueObjects\SaleSettings;
use DateTimeImmutable;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Attributes\Validation\DateFormat;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\WithCast;
use Spatie\LaravelData\Casts\DateTimeInterfaceCast;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapInputName(SnakeCaseMapper::class)]
final class SaleSettingsDTO extends Data
{
    /** Plain dates, plus the ATOM form alz-core itself returns, so a client can send a date back untouched. */
    private const array DATE_FORMATS = ['Y-m-d', DATE_ATOM];

    public function __construct(
        public readonly string $saleReason,
        public readonly ?string $saleComments,
        #[DateFormat(self::DATE_FORMATS), WithCast(DateTimeInterfaceCast::class, format: self::DATE_FORMATS)]
        public readonly ?DateTimeImmutable $saleStartDate,
        #[DateFormat(self::DATE_FORMATS), WithCast(DateTimeInterfaceCast::class, format: self::DATE_FORMATS)]
        public readonly ?DateTimeImmutable $saleEndDate,
        #[Min(0)]
        public readonly ?int $saleEndsStock,
        public readonly ?SaleRemovalReason $removalReason,
    ) {}

    public function toDomain(): SaleSettings
    {
        return new SaleSettings(
            saleReason: $this->saleReason,
            saleComments: $this->saleComments,
            saleStartDate: $this->saleStartDate,
            saleEndDate: $this->saleEndDate,
            saleEndsStock: $this->saleEndsStock,
            removalReason: $this->removalReason,
        );
    }
}
