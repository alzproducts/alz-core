<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired;

use App\Domain\Shared\ValueObjects\DateFormat;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

final readonly class PreorderInfo
{
    private const string MARKER = 'preorder';

    private const string DATED_MARKER = self::MARKER . ':';

    private const string LEADING_DATE_PATTERN = '#^\d{1,2}/\d{1,2}/\d{4}(?!\d)#';

    public function __construct(
        public bool $isPreorder,
        public ?CarbonImmutable $date = null,
    ) {}

    public static function fromComments(?string $comments, int $orderExternalId, ?int $productId): self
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

        return self::fromDateText($dateStr, $orderExternalId, $productId);
    }

    private static function fromDateText(string $dateStr, int $orderExternalId, ?int $productId): self
    {
        if ($dateStr === '') {
            return new self(true);
        }

        $date = self::parseLeadingDate($dateStr);

        if ($date === null) {
            Log::warning('Unreadable preorder date on ShopWired order line, stored as an undated preorder', [
                'order_external_id' => $orderExternalId,
                'product_id' => $productId,
            ]);
        }

        return new self(true, $date);
    }

    private static function parseLeadingDate(string $text): ?CarbonImmutable
    {
        if (\preg_match(self::LEADING_DATE_PATTERN, $text, $matches) !== 1) {
            return null;
        }

        return CarbonImmutable::createFromFormat('!' . DateFormat::DEFAULT_DATE_FORMAT, $matches[0]);
    }
}
