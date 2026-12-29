<?php

declare(strict_types=1);

namespace App\Application\Catalog\Results;

use App\Domain\ValueObjects\PaginatedList;

final readonly class ImageQualityReportResult
{
    /**
     * @param PaginatedList<ImageQualityReportRowDTO> $rows
     */
    public function __construct(
        public PaginatedList $rows,
        public ImageQualityProgressDTO $progress,
    ) {}
}
