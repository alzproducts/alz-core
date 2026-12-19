<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\ContactSubmission\Enums;

use App\Domain\ContactSubmission\Enums\ContactSubmissionAnnotationField;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ContactSubmissionAnnotationField::class)]
final class ContactSubmissionAnnotationFieldTest extends TestCase
{
    /**
     * @return iterable<string, array{ContactSubmissionAnnotationField}>
     */
    public static function annotationFields(): iterable
    {
        yield 'is potential quote' => [ContactSubmissionAnnotationField::IsPotentialQuote];
        yield 'notes' => [ContactSubmissionAnnotationField::Notes];
        yield 'quoted at' => [ContactSubmissionAnnotationField::QuotedAt];
    }

    #[Test]
    #[DataProvider('annotationFields')]
    public function every_annotation_can_be_cleared(ContactSubmissionAnnotationField $field): void
    {
        self::assertTrue($field->isClearable());
    }
}
