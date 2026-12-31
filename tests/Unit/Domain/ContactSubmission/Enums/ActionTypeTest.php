<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\ContactSubmission\Enums;

use App\Domain\ContactSubmission\Enums\ActionType;
use App\Domain\ContactSubmission\Exceptions\ActionTypeMismatchException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ActionType::class)]
final class ActionTypeTest extends TestCase
{
    #[Test]
    #[DataProvider('labelProvider')]
    public function it_returns_correct_label_for_each_case(ActionType $type, string $expectedLabel): void
    {
        self::assertSame($expectedLabel, $type->label());
    }

    /**
     * @return array<string, array{ActionType, string}>
     */
    public static function labelProvider(): array
    {
        return [
            'HelpScout returns HelpScout' => [ActionType::HelpScout, 'HelpScout'],
            'LeadReceived returns Lead Received' => [ActionType::LeadReceived, 'Lead Received'],
            'QuoteIssued returns Quote Issued' => [ActionType::QuoteIssued, 'Quote Issued'],
        ];
    }

    #[Test]
    public function enum_has_expected_case_count(): void
    {
        self::assertCount(3, ActionType::cases());
    }

    #[Test]
    public function backing_values_match_database_constraint(): void
    {
        self::assertSame('helpscout', ActionType::HelpScout->value);
        self::assertSame('lead_received', ActionType::LeadReceived->value);
        self::assertSame('quote_issued', ActionType::QuoteIssued->value);
    }

    #[Test]
    public function must_be_passes_for_the_expected_type(): void
    {
        $this->expectNotToPerformAssertions();

        ActionType::HelpScout->mustBe(ActionType::HelpScout, 'action-1');
    }

    #[Test]
    public function must_be_throws_for_another_type(): void
    {
        $this->expectException(ActionTypeMismatchException::class);

        ActionType::LeadReceived->mustBe(ActionType::HelpScout, 'action-1');
    }
}
