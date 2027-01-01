<?php

declare(strict_types=1);

namespace Tests\Advanced\AdSpend;

use App\Application\AdSpend\DTOs\ProductDailySpendDTO;
use App\Application\Contracts\AdSpend\ProductSpendClientInterface;
use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\ValueObjects\DateRange;
use App\Infrastructure\BingAds\Transformers\BingAdsProductSpendCsvTransformer;
use App\Infrastructure\GoogleAds\Transformers\ProductSpendRowTransformer;
use Google\Ads\GoogleAds\V25\Common\Metrics;
use Google\Ads\GoogleAds\V25\Common\Segments;
use Google\Ads\GoogleAds\V25\Resources\Campaign;
use Google\Ads\GoogleAds\V25\Services\GoogleAdsRow;
use Microsoft\MsAds\Rest\Model\ReportingService\ProductDimensionPerformanceReportColumn as Column;
use Override;
use PHPUnit\Framework\Assert;

/**
 * One ad platform's product spend, which it may restate at any time. It answers in the platform's own report format, read by the
 * platform's real transformer. Bing may split a product's day over several report lines; Google gives one row for each.
 *
 * @phpstan-import-type Spend from SpendRows
 * @phpstan-type ReportLine array{date: string, campaignId: int, item: string, spend: Spend}
 */
final class InMemoryAdPlatform implements ProductSpendClientInterface
{
    public private(set) SpendRows $shown;

    /** @var list<array{from: string, to: string}> the windows the sync under way has fetched */
    public private(set) array $fetched = [];

    /** @var array<string, list<ReportLine>> */
    private array $report = [];

    /**
     * @param positive-int $fetchWindowDays
     */
    public function __construct(
        private readonly AdPlatform $platform,
        private readonly int $fetchWindowDays,
        private readonly SyncStop $stop,
    ) {
        $this->shown = SpendRows::none();
    }

    /**
     * @param list<Spend> $lines the product's spend that day as the report splits it; none drops the day
     */
    public function restate(string $date, int $campaignId, string $item, array $lines): void
    {
        if ($this->platform === AdPlatform::Google) {
            $item = \mb_strtolower($item);
            $lines = \array_slice($lines, 0, 1);
        }

        $this->report["{$date}|{$campaignId}|{$item}"] = \array_map(
            static fn(array $spend): array => ['date' => $date, 'campaignId' => $campaignId, 'item' => $item, 'spend' => $spend],
            $lines,
        );
        $this->shown = $lines === []
            ? $this->shown->without($date, $campaignId, $item)
            : $this->shown->with($date, $campaignId, $item, [
                'micros' => \array_sum(\array_column($lines, 'micros')),
                'clicks' => \array_sum(\array_column($lines, 'clicks')),
                'impressions' => \array_sum(\array_column($lines, 'impressions')),
            ]);
    }

    public function startSync(): void
    {
        $this->fetched = [];
    }

    #[Override]
    public function platform(): AdPlatform
    {
        return $this->platform;
    }

    #[Override]
    public function fetchWindowDays(): int
    {
        return $this->fetchWindowDays;
    }

    #[Override]
    public function reportTimeZone(): ?string
    {
        return $this->platform === AdPlatform::Google ? 'Europe/London' : null;
    }

    /**
     * @return list<ProductDailySpendDTO>
     */
    #[Override]
    public function getProductDailySpend(DateRange $range): array
    {
        $from = $range->from->format('Y-m-d');
        $to = $range->to->format('Y-m-d');
        $days = $range->from->diff($range->to)->days + 1;
        Assert::assertLessThanOrEqual($this->fetchWindowDays, $days, 'A fetch spans more days than the client allows');

        $this->stop->beforeFetch();
        $this->fetched[] = ['from' => $from, 'to' => $to];

        $lines = \array_values(\array_filter(
            \array_merge(...\array_values($this->report)),
            static fn(array $line): bool => $line['date'] >= $from && $line['date'] <= $to,
        ));

        return $this->platform === AdPlatform::Google
            ? \array_map(static fn(array $line): ProductDailySpendDTO => ProductSpendRowTransformer::toProductDailySpend(self::googleRow($line)), $lines)
            : BingAdsProductSpendCsvTransformer::toProductDailySpend(self::bingCsv($lines));
    }

    /**
     * @param ReportLine $line
     */
    private static function googleRow(array $line): GoogleAdsRow
    {
        return new GoogleAdsRow([
            'campaign' => new Campaign(['id' => $line['campaignId']]),
            'metrics' => new Metrics([
                'cost_micros' => $line['spend']['micros'],
                'clicks' => $line['spend']['clicks'],
                'impressions' => $line['spend']['impressions'],
            ]),
            'segments' => new Segments(['date' => $line['date'], 'product_item_id' => $line['item']]),
        ]);
    }

    /**
     * @param list<ReportLine> $lines
     */
    private static function bingCsv(array $lines): string
    {
        $rows = [BingAdsProductSpendCsvTransformer::COLUMNS];
        foreach ($lines as $line) {
            $values = [
                Column::TIME_PERIOD => $line['date'],
                Column::CAMPAIGN_ID => (string) $line['campaignId'],
                Column::MERCHANT_PRODUCT_ID => $line['item'],
                Column::SPEND => \sprintf('%d.%06d', \intdiv($line['spend']['micros'], 1_000_000), $line['spend']['micros'] % 1_000_000),
                Column::CLICKS => (string) $line['spend']['clicks'],
                Column::IMPRESSIONS => (string) $line['spend']['impressions'],
            ];
            $rows[] = \array_map(static fn(string $column): string => $values[$column], BingAdsProductSpendCsvTransformer::COLUMNS);
        }

        return "\u{FEFF}" . \implode('', \array_map(
            static fn(array $row): string => \implode(',', \array_map(
                static fn(string $value): string => '"' . \str_replace('"', '""', $value) . '"',
                $row,
            )) . "\r\n",
            $rows,
        ));
    }
}
