<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Conversion\Transformers;

use App\Application\Conversion\QuoteConversionDetailsDTO;
use App\Application\Conversion\Transformers\ConversionUploadTransformer;
use App\Domain\ContactSubmission\Enums\ContactReason;
use App\Domain\ContactSubmission\ValueObjects\ConsentStatus;
use App\Domain\ContactSubmission\ValueObjects\ContactFormData;
use App\Domain\ContactSubmission\ValueObjects\ContactSubmission;
use App\Domain\ContactSubmission\ValueObjects\MarketingAttribution;
use App\Domain\ContactSubmission\ValueObjects\SubmissionContext;
use App\Domain\Exceptions\Data\InsufficientDataException;
use App\Domain\Exceptions\Data\MalformedStoredDataException;
use DateTimeImmutable;
use DateTimeInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConversionUploadTransformer::class)]
final class ConversionUploadTransformerTest extends TestCase
{
    private const string CLICK_ID = 'CjwKCAjwTestGclid12345';

    private const string SUBMITTED_AT = '2026-12-01T09:30:00+00:00';

    #[Test]
    public function a_lead_converts_when_it_was_submitted_and_carries_no_value(): void
    {
        $upload = ConversionUploadTransformer::forLead(self::CLICK_ID, self::submission(self::SUBMITTED_AT));

        self::assertSame(self::CLICK_ID, $upload->clickId);
        self::assertSame('customer@example.com', $upload->email);
        self::assertSame('07700 900123', $upload->phone);
        self::assertSame(self::SUBMITTED_AT, $upload->convertedAt->format(DateTimeInterface::ATOM));
        self::assertNull($upload->value);
    }

    #[Test]
    public function refuses_a_lead_without_a_click_id(): void
    {
        try {
            ConversionUploadTransformer::forLead(null, self::submission(self::SUBMITTED_AT));
            self::fail('Expected InsufficientDataException');
        } catch (InsufficientDataException $e) {
            self::assertSame('a click ID for the ad platform conversion upload', $e->requirement);
        }
    }

    #[Test]
    public function refuses_a_lead_without_a_submission_time(): void
    {
        try {
            ConversionUploadTransformer::forLead(self::CLICK_ID, self::submission(null));
            self::fail('Expected InsufficientDataException');
        } catch (InsufficientDataException $e) {
            self::assertSame('a submission timestamp for conversion time', $e->requirement);
        }
    }

    #[Test]
    public function a_quote_converts_at_its_own_time_with_its_ex_vat_value(): void
    {
        $upload = ConversionUploadTransformer::forQuote(
            self::CLICK_ID,
            self::submission(self::SUBMITTED_AT),
            new QuoteConversionDetailsDTO(valueGbpExVat: 250.50, rawConvertedAt: '2026-12-05T14:00:00+00:00'),
        );

        self::assertSame(self::CLICK_ID, $upload->clickId);
        self::assertSame('customer@example.com', $upload->email);
        self::assertSame('07700 900123', $upload->phone);
        self::assertSame('2026-12-05T14:00:00+00:00', $upload->convertedAt->format(DateTimeInterface::ATOM));
        self::assertSame(250.50, $upload->value?->toNet());
    }

    #[Test]
    public function a_quote_needs_no_submission_time(): void
    {
        $upload = ConversionUploadTransformer::forQuote(
            self::CLICK_ID,
            self::submission(null),
            new QuoteConversionDetailsDTO(valueGbpExVat: 10.00, rawConvertedAt: '2026-12-05T14:00:00+00:00'),
        );

        self::assertSame('2026-12-05T14:00:00+00:00', $upload->convertedAt->format(DateTimeInterface::ATOM));
    }

    #[Test]
    public function refuses_a_quote_without_a_click_id(): void
    {
        $this->expectException(InsufficientDataException::class);

        ConversionUploadTransformer::forQuote(
            null,
            self::submission(self::SUBMITTED_AT),
            new QuoteConversionDetailsDTO(valueGbpExVat: 10.00, rawConvertedAt: '2026-12-05T14:00:00+00:00'),
        );
    }

    #[Test]
    public function refuses_a_quote_whose_stored_conversion_time_is_unreadable(): void
    {
        $this->expectException(MalformedStoredDataException::class);

        ConversionUploadTransformer::forQuote(
            self::CLICK_ID,
            self::submission(self::SUBMITTED_AT),
            new QuoteConversionDetailsDTO(valueGbpExVat: 10.00, rawConvertedAt: 'not a date'),
        );
    }

    private static function submission(?string $submittedAt): ContactSubmission
    {
        return new ContactSubmission(
            form: new ContactFormData(
                name: 'Lead Customer',
                email: 'customer@example.com',
                reason: ContactReason::QuotationRequest,
                message: 'Please quote for X.',
                phone: '07700 900123',
            ),
            consent: ConsentStatus::denied(),
            attribution: new MarketingAttribution(),
            context: new SubmissionContext(
                clientTimestamp: new DateTimeImmutable('2026-11-30T08:00:00+00:00'),
                ipAddress: '127.0.0.1',
            ),
            submittedAt: $submittedAt === null ? null : new DateTimeImmutable($submittedAt),
        );
    }
}
