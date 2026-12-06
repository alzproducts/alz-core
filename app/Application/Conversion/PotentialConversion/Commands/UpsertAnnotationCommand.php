<?php

declare(strict_types=1);

namespace App\Application\Conversion\PotentialConversion\Commands;

use App\Domain\ContactSubmission\Enums\ContactSubmissionAnnotationField;
use App\Domain\Shared\Validation\Concerns\AssertsMergePatchColumnsTrait;
use Webmozart\Assert\Assert;

final readonly class UpsertAnnotationCommand
{
    use AssertsMergePatchColumnsTrait;

    /**
     * @param array<string, scalar>                       $valuesToSet
     * @param list<ContactSubmissionAnnotationField>      $columnsToClear
     */
    public function __construct(
        public string $sourceId,
        public array $valuesToSet,
        public array $columnsToClear,
    ) {
        Assert::uuid($sourceId, 'sourceId must be a UUID');

        self::assertMergePatchColumns(ContactSubmissionAnnotationField::cases(), $valuesToSet, $columnsToClear);
    }
}
