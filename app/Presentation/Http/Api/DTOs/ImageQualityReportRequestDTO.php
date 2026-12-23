<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\DTOs;

use App\Application\Catalog\Enums\ProductImageQualityTier;
use App\Application\Catalog\Queries\ImageQualityReportQueryParams;
use App\Domain\Shared\Pagination\ValueObjects\PageRequest;
use Spatie\LaravelData\Attributes\Validation\IntegerType;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Data;

final class ImageQualityReportRequestDTO extends Data
{
    /** Keeps `(page - 1) * per_page` inside PostgreSQL's bigint OFFSET. */
    private const int MAX_PAGE = 1_000_000;

    public function __construct(
        #[Nullable]
        public readonly ?ProductImageQualityTier $tier = null,
        #[IntegerType, Min(1), Max(1000)]
        public readonly int $per_page = 500,
        #[IntegerType, Min(1), Max(self::MAX_PAGE)]
        public readonly int $page = 1,
    ) {}

    public function toQuery(): ImageQualityReportQueryParams
    {
        return new ImageQualityReportQueryParams(
            pagination: PageRequest::from(page: $this->page, perPage: $this->per_page),
            lowestTier: $this->tier,
        );
    }
}
