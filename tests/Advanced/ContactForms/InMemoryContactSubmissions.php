<?php

declare(strict_types=1);

namespace Tests\Advanced\ContactForms;

use App\Application\Contracts\ContactSubmission\ContactSubmissionRepositoryInterface;
use App\Domain\ContactSubmission\ValueObjects\ContactSubmission;
use LogicException;
use Override;

final class InMemoryContactSubmissions implements ContactSubmissionRepositoryInterface
{
    /**
     * @var array<string, ContactSubmission>
     */
    private array $submissions = [];

    #[Override]
    public function save(ContactSubmission $submission): string
    {
        $id = \sprintf('0b7e4c1a-5d2f-4e8b-9a63-%012d', \count($this->submissions) + 1);
        $this->submissions[$id] = $submission;

        return $id;
    }

    #[Override]
    public function findById(string $id): ContactSubmission
    {
        return $this->submissions[$id] ?? throw new LogicException("No submission {$id}");
    }

    #[Override]
    public function existsById(string $id): bool
    {
        return isset($this->submissions[$id]);
    }
}
