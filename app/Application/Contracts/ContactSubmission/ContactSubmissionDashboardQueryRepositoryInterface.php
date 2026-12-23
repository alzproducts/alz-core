<?php

declare(strict_types=1);

namespace App\Application\Contracts\ContactSubmission;

use App\Application\ContactSubmission\DTOs\ContactSubmissionListItemDTO;
use App\Domain\ContactSubmission\Enums\ContactSubmissionView;
use App\Domain\ContactSubmission\ValueObjects\PotentialConversionStage;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Shared\Pagination\ValueObjects\PageRequest;
use App\Domain\ValueObjects\PaginatedList;

interface ContactSubmissionDashboardQueryRepositoryInterface
{
    /**
     * @return PaginatedList<ContactSubmissionListItemDTO>
     *
     * @throws DatabaseExceptionInterface
     */
    public function paginateView(ContactSubmissionView $view, PageRequest $pagination): PaginatedList;

    /**
     * @throws RecordNotFoundException
     * @throws DatabaseExceptionInterface
     */
    public function findStageById(string $sourceId): PotentialConversionStage;
}
