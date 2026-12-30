<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Application\Catalog\Queries\ImageQualityReportQueryParams;
use App\Application\Catalog\Results\ImageQualityReportResult;
use App\Application\Contracts\Catalog\ImageQualityReportQueryRepositoryInterface;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use Psr\Log\LoggerInterface;

final readonly class GetImageQualityReportUseCase
{
    public function __construct(
        private ImageQualityReportQueryRepositoryInterface $reports,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws DatabaseExceptionInterface
     */
    public function execute(ImageQualityReportQueryParams $params): ImageQualityReportResult
    {
        $this->logger->info('Building image quality report', [
            'lowest_tier' => $params->lowestTier?->value,
            'page' => $params->pagination->page,
            'per_page' => $params->pagination->perPage,
        ]);

        $result = $this->reports->report($params);

        $this->logger->info('Built image quality report', [
            'total' => $result->rows->total,
            'returned' => \count($result->rows->items),
        ]);

        return $result;
    }
}
