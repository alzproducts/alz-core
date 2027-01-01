<?php

declare(strict_types=1);

namespace Tests\Advanced\AdSpend;

use App\Application\AdSpend\DTOs\ProductDailySpendDTO;
use App\Application\Contracts\AdSpend\AdProductDailySpendRepositoryInterface;
use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\ValueObjects\DateRange;
use Override;
use PHPUnit\Framework\Assert;

/**
 * The spend table as the repository's contract words it: a save replaces the platform's rows dated within the range, or does nothing.
 */
final class InMemorySpendTable implements AdProductDailySpendRepositoryInterface
{
    private const int MICROS_PER_UNIT = 1_000_000;

    /** @var array<string, SpendRows> */
    private array $rows = [];

    public function __construct(
        private readonly SyncStop $stop,
    ) {}

    public function rowsOf(AdPlatform $platform): SpendRows
    {
        return $this->rows[$platform->value] ?? SpendRows::none();
    }

    #[Override]
    public function replaceRange(AdPlatform $platform, DateRange $range, array $rows): void
    {
        $this->stop->beforeSave();

        $kept = $this->rowsOf($platform)->outside($range->from->format('Y-m-d'), $range->to->format('Y-m-d'));
        $this->rows[$platform->value] = $kept->and(self::stored($rows));

        $this->stop->afterSave();
    }

    /**
     * @param list<ProductDailySpendDTO> $rows
     */
    private static function stored(array $rows): SpendRows
    {
        $stored = SpendRows::none();
        foreach ($rows as $row) {
            // intentional: Postgres refuses an upsert that gives one key twice, so the real save would fail here.
            Assert::assertFalse($stored->has($row->date, $row->campaignId, $row->productItemId), 'One save was given two rows for one key');

            $stored = $stored->with($row->date, $row->campaignId, $row->productItemId, [
                'micros' => self::micros($row->cost),
                'clicks' => $row->clicks,
                'impressions' => $row->impressions,
            ]);
        }

        return $stored;
    }

    private static function micros(string $cost): int
    {
        Assert::assertMatchesRegularExpression('/^\d+(\.\d{1,6})?$/', $cost, 'A cost is not a decimal that the cost column keeps whole');

        return (int) \round((float) $cost * self::MICROS_PER_UNIT);
    }
}
