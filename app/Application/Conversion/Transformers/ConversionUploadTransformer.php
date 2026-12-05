<?php

declare(strict_types=1);

namespace App\Application\Conversion\Transformers;

use App\Application\Conversion\ConversionUploadDTO;
use App\Application\Conversion\QuoteConversionDetailsDTO;
use App\Domain\ContactSubmission\ValueObjects\ContactSubmission;
use App\Domain\Exceptions\Data\InsufficientDataException;
use App\Domain\Exceptions\Data\MalformedStoredDataException;
use App\Domain\Shared\Money\ValueObjects\Money;
use DateMalformedStringException;
use DateTimeImmutable;

final readonly class ConversionUploadTransformer
{
    /**
     * @throws InsufficientDataException
     */
    public static function forLead(?string $clickId, ContactSubmission $submission): ConversionUploadDTO
    {
        $clickId = self::requireClickId($clickId);

        $submittedAt = $submission->submittedAt;
        if ($submittedAt === null) {
            throw new InsufficientDataException('ContactSubmission', 'a submission timestamp for conversion time');
        }

        return new ConversionUploadDTO(
            clickId: $clickId,
            email: $submission->form->email,
            convertedAt: $submittedAt,
            value: null,
            phone: $submission->form->phone,
        );
    }

    /**
     * @throws InsufficientDataException
     * @throws MalformedStoredDataException
     */
    public static function forQuote(?string $clickId, ContactSubmission $submission, QuoteConversionDetailsDTO $details): ConversionUploadDTO
    {
        return new ConversionUploadDTO(
            clickId: self::requireClickId($clickId),
            email: $submission->form->email,
            convertedAt: self::parseConvertedAt($details->convertedAt),
            value: Money::exclusive($details->value),
            phone: $submission->form->phone,
        );
    }

    /**
     * @throws InsufficientDataException
     */
    private static function requireClickId(?string $clickId): string
    {
        if ($clickId === null) {
            throw new InsufficientDataException('ContactSubmission', 'a click ID for the ad platform conversion upload');
        }

        return $clickId;
    }

    /**
     * @throws MalformedStoredDataException
     */
    private static function parseConvertedAt(string $convertedAt): DateTimeImmutable
    {
        try {
            return new DateTimeImmutable($convertedAt);
        } catch (DateMalformedStringException $e) {
            throw new MalformedStoredDataException(
                'ConversionJobPayload',
                'converted_at must be a parseable date string',
                previous: $e,
            );
        }
    }
}
