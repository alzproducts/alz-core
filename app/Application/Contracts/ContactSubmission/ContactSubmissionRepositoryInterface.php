<?php

declare(strict_types=1);

namespace App\Application\Contracts\ContactSubmission;

use App\Domain\ContactSubmission\ValueObjects\ContactSubmission;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\Data\MalformedStoredDataException;

interface ContactSubmissionRepositoryInterface
{
    /**
     * @throws DatabaseExceptionInterface
     */
    public function save(ContactSubmission $submission): string;

    /**
     * @throws RecordNotFoundException
     * @throws MalformedStoredDataException
     * @throws DatabaseExceptionInterface
     */
    public function findById(string $id): ContactSubmission;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function existsById(string $id): bool;
}
