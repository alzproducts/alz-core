<?php

declare(strict_types=1);

namespace App\Application\Conversion;

use App\Domain\Exceptions\Data\MalformedStoredDataException;
use App\Domain\Shared\Money\ValueObjects\Money;
use DateMalformedStringException;
use DateTimeImmutable;

final readonly class QuoteConversionDetailsDTO
{
    public function __construct(
        public float $valueGbpExVat,
        public string $rawConvertedAt,
    ) {}

    public function value(): Money
    {
        return Money::exclusive($this->valueGbpExVat);
    }

    /**
     * @throws MalformedStoredDataException
     */
    public function convertedAt(): DateTimeImmutable
    {
        try {
            return new DateTimeImmutable($this->rawConvertedAt);
        } catch (DateMalformedStringException $e) {
            throw new MalformedStoredDataException(
                'ConversionJobPayload',
                'converted_at must be a parseable date string',
                previous: $e,
            );
        }
    }
}
