<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired;

use App\Domain\Exceptions\Api\InvalidApiResponseException;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;

final readonly class PreorderInfo
{
    private const string MARKER = 'preorder';

    private const string DATED_MARKER = self::MARKER . ':';

    private const string DATE_FORMAT = 'd/m/Y';

    public function __construct(
        public bool $isPreorder,
        public ?CarbonImmutable $date = null,
    ) {}

    /**
     * @throws InvalidApiResponseException
     */
    public static function fromComments(?string $comments): self
    {
        if ($comments === null || $comments === '') {
            return new self(false);
        }

        $lower = \mb_strtolower($comments);
        $pos = \mb_strpos($lower, self::DATED_MARKER);

        if ($pos === false) {
            return new self(\str_contains($lower, self::MARKER));
        }

        $dateStr = \mb_trim(\mb_substr($comments, $pos + \mb_strlen(self::DATED_MARKER)));

        if ($dateStr === '') {
            return new self(true);
        }

        return new self(true, self::parseDate($dateStr));
    }

    /**
     * @throws InvalidApiResponseException
     */
    private static function parseDate(string $dateStr): CarbonImmutable
    {
        try {
            return CarbonImmutable::createFromFormat('!' . self::DATE_FORMAT, $dateStr)
                ?? throw new InvalidFormatException($dateStr);
        } catch (InvalidFormatException $e) {
            throw new InvalidApiResponseException(
                'ShopWired',
                "Invalid preorder date format '{$dateStr}' in product comments. Expected DD/MM/YYYY.",
                previous: $e,
            );
        }
    }
}
