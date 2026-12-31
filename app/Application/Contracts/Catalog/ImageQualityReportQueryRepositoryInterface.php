<?php

declare(strict_types=1);

namespace App\Application\Contracts\Catalog;

use App\Application\Catalog\Queries\ImageQualityReportQueryParams;
use App\Application\Catalog\Results\ImageQualityReportResult;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;

interface ImageQualityReportQueryRepositoryInterface
{
    /**
     * The active products with an image that needs work: those with an image too small for Google first, then the most popular.
     *
     * @throws DatabaseExceptionInterface
     */
    public function report(ImageQualityReportQueryParams $params): ImageQualityReportResult;
}
