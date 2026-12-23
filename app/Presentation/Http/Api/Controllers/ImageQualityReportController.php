<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\Controllers;

use App\Application\Catalog\UseCases\GetImageQualityReportUseCase;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Presentation\Http\Api\DTOs\ImageQualityReportRequestDTO;
use App\Presentation\Http\Api\Resources\ImageQualityReportRowResource;
use App\Presentation\Http\Api\Traits\BuildsPaginatedResponseTrait;
use Illuminate\Http\Resources\Json\ResourceCollection;

final readonly class ImageQualityReportController
{
    use BuildsPaginatedResponseTrait;

    public function __construct(
        private GetImageQualityReportUseCase $getReport,
    ) {}

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function __invoke(ImageQualityReportRequestDTO $data): ResourceCollection
    {
        $report = $this->getReport->execute($data->toQuery());

        return $this->paginatedResponse($report->rows, ImageQualityReportRowResource::class)->additional([
            'progress' => [
                'images' => $report->progress->images,
                'images_with_uploaded_master' => $report->progress->imagesWithUploadedMaster,
                'images_with_side_under_500' => $report->progress->imagesWithSmallSide,
            ],
        ]);
    }
}
