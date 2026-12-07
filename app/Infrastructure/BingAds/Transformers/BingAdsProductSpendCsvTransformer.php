<?php

declare(strict_types=1);

namespace App\Infrastructure\BingAds\Transformers;

use App\Application\AdSpend\DTOs\ProductDailySpendDTO;
use App\Infrastructure\BingAds\Exceptions\InvalidBingAdsResponseException;
use Microsoft\MsAds\Rest\Model\ReportingService\ProductDimensionPerformanceReportColumn as Column;

/**
 * Reads a product dimension performance report CSV (column header row first) into one row per date, campaign and merchant product id.
 *
 * @phpstan-type SpendRow array{date: string, campaignId: int, productItemId: string, spend: numeric-string, clicks: int, impressions: int}
 */
final class BingAdsProductSpendCsvTransformer
{
    /**
     * @var list<string>
     */
    public const array COLUMNS = [
        Column::TIME_PERIOD,
        Column::CAMPAIGN_ID,
        Column::MERCHANT_PRODUCT_ID,
        Column::SPEND,
        Column::CLICKS,
        Column::IMPRESSIONS,
    ];

    private const int SPEND_SCALE = 6;

    /**
     * @return list<ProductDailySpendDTO>
     *
     * @throws InvalidBingAdsResponseException
     */
    public static function toProductDailySpend(string $csv): array
    {
        $lines = self::parseLines($csv);
        $header = \array_shift($lines);

        if ($header === null) {
            return [];
        }

        return \array_map(self::toDto(...), \array_values(self::sumByKey(self::columnMap($header), $lines)));
    }

    /**
     * The report can split a product's day across attributes not requested, which would collide on the stored key.
     *
     * @param array<string, int> $columns
     * @param list<list<string|null>> $lines
     *
     * @return array<string, SpendRow>
     *
     * @throws InvalidBingAdsResponseException
     */
    private static function sumByKey(array $columns, array $lines): array
    {
        $rows = [];

        foreach ($lines as $index => $line) {
            if ($line === [null] || $line === ['']) {
                continue;
            }

            $row = self::toRow($line, $columns, $index + 2);
            $key = "{$row['date']}|{$row['campaignId']}|{$row['productItemId']}";
            $rows[$key] = isset($rows[$key]) ? self::sum($rows[$key], $row) : $row;
        }

        return $rows;
    }

    /**
     * @return list<list<string|null>>
     *
     * @throws InvalidBingAdsResponseException
     */
    private static function parseLines(string $csv): array
    {
        $stream = \fopen('php://temp', 'rb+');
        if ($stream === false) {
            throw InvalidBingAdsResponseException::malformedCsv('Failed to create temp stream');
        }

        \fwrite($stream, \preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? $csv);
        \rewind($stream);

        $lines = [];
        while (($line = \fgetcsv($stream, null, ',', '"', '')) !== false) {
            $lines[] = $line;
        }
        \fclose($stream);

        return $lines;
    }

    /**
     * @param list<string|null> $header
     *
     * @return array<string, int>
     *
     * @throws InvalidBingAdsResponseException
     */
    private static function columnMap(array $header): array
    {
        $map = \array_flip(\array_map(static fn(?string $name): string => \mb_trim($name ?? ''), $header));

        foreach (self::COLUMNS as $column) {
            if (!isset($map[$column])) {
                throw InvalidBingAdsResponseException::missingColumn($column);
            }
        }

        return $map;
    }

    /**
     * @param list<string|null> $line
     * @param array<string, int> $columns
     *
     * @return SpendRow
     *
     * @throws InvalidBingAdsResponseException
     */
    private static function toRow(array $line, array $columns, int $lineNumber): array
    {
        $date = self::value($line, $columns, Column::TIME_PERIOD, $lineNumber);
        $campaignId = self::value($line, $columns, Column::CAMPAIGN_ID, $lineNumber);

        if (\preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            throw InvalidBingAdsResponseException::invalidValue(Column::TIME_PERIOD, "Expected YYYY-MM-DD at line {$lineNumber}");
        }
        if (\preg_match('/^\d+$/', $campaignId) !== 1) {
            throw InvalidBingAdsResponseException::invalidValue(Column::CAMPAIGN_ID, "Expected numeric at line {$lineNumber}");
        }

        return [
            'date' => $date,
            'campaignId' => (int) $campaignId,
            'productItemId' => self::value($line, $columns, Column::MERCHANT_PRODUCT_ID, $lineNumber),
            'spend' => self::spend($line, $columns, $lineNumber),
            'clicks' => (int) self::value($line, $columns, Column::CLICKS, $lineNumber),
            'impressions' => (int) self::value($line, $columns, Column::IMPRESSIONS, $lineNumber),
        ];
    }

    /**
     * @param list<string|null> $line
     * @param array<string, int> $columns
     *
     * @return numeric-string
     *
     * @throws InvalidBingAdsResponseException
     */
    private static function spend(array $line, array $columns, int $lineNumber): string
    {
        $spend = self::value($line, $columns, Column::SPEND, $lineNumber);

        if (!\is_numeric($spend) || (float) $spend < 0) {
            throw InvalidBingAdsResponseException::invalidValue(Column::SPEND, "Expected a non-negative number at line {$lineNumber}");
        }

        return $spend;
    }

    /**
     * @param list<string|null> $line
     * @param array<string, int> $columns
     *
     * @throws InvalidBingAdsResponseException
     */
    private static function value(array $line, array $columns, string $column, int $lineNumber): string
    {
        $index = $columns[$column] ?? null;
        $value = $index === null ? null : ($line[$index] ?? null);

        return $value ?? throw InvalidBingAdsResponseException::invalidValue($column, "Missing value at line {$lineNumber}");
    }

    /**
     * @param SpendRow $a
     * @param SpendRow $b
     *
     * @return SpendRow
     */
    private static function sum(array $a, array $b): array
    {
        return [
            ...$a,
            'spend' => \bcadd($a['spend'], $b['spend'], self::SPEND_SCALE),
            'clicks' => $a['clicks'] + $b['clicks'],
            'impressions' => $a['impressions'] + $b['impressions'],
        ];
    }

    /**
     * @param SpendRow $row
     */
    private static function toDto(array $row): ProductDailySpendDTO
    {
        return new ProductDailySpendDTO(
            date: $row['date'],
            campaignId: $row['campaignId'],
            productItemId: $row['productItemId'],
            cost: $row['spend'],
            clicks: $row['clicks'],
            impressions: $row['impressions'],
        );
    }
}
