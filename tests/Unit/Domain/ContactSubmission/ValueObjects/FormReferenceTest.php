<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\ContactSubmission\ValueObjects;

use App\Domain\ContactSubmission\ValueObjects\FormReference;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(FormReference::class)]
final class FormReferenceTest extends TestCase
{
    #[Test]
    public function the_reference_is_the_submission_id_without_its_hyphens(): void
    {
        $reference = FormReference::fromSubmissionId('0b7e4c1a-5d2f-4e8b-9a63-7c1d2e3f4a5b');

        self::assertSame('0b7e4c1a5d2f4e8b9a637c1d2e3f4a5b', $reference->value);
    }

    #[Test]
    public function an_id_that_could_break_out_of_the_search_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        FormReference::fromSubmissionId('0b7e" OR subject:"x');
    }
}
