<?php

declare(strict_types=1);

namespace App\Application\Contracts\Catalog;

use App\Application\Catalog\Queries\ImageQualityReportQueryParams;
use App\Application\Catalog\Results\ImageQualityReportResult;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;

interface ImageQualityReportQueryRepositoryInterface
{
    /**
     * The active products with an image that needs work: those with an image too small for Google first, then the most popular.
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function report(ImageQualityReportQueryParams $params): ImageQualityReportResult;
}
