<?php

declare(strict_types=1);

namespace App\Infrastructure\BingAds\Transformers;

use App\Domain\AdSpend\ValueObjects\CampaignMetrics;
use App\Infrastructure\BingAds\Exceptions\InvalidBingAdsResponseException;
use LogicException;
use Microsoft\MsAds\Rest\Model\ReportingService\CampaignPerformanceReportColumn as Column;

final readonly class BingAdsCsvTransformer
{
    private const string COL_CAMPAIGN_ID = Column::CAMPAIGN_ID;
    private const string COL_CAMPAIGN_NAME = Column::CAMPAIGN_NAME;
    private const string COL_TIME_PERIOD = Column::TIME_PERIOD;
    private const string COL_SPEND = Column::SPEND;
    private const string COL_CLICKS = Column::CLICKS;
    private const string COL_IMPRESSIONS = Column::IMPRESSIONS;
    private const string COL_CONVERSIONS = Column::CONVERSIONS;

    /**
     * @var list<string>
     */
    public const array COLUMNS = [
        self::COL_CAMPAIGN_ID,
        self::COL_CAMPAIGN_NAME,
        self::COL_TIME_PERIOD,
        self::COL_SPEND,
        self::COL_CLICKS,
        self::COL_IMPRESSIONS,
        self::COL_CONVERSIONS,
    ];

    /**
     * @return list<CampaignMetrics>
     *
     * @throws InvalidBingAdsResponseException
     */
    public static function toCampaignMetrics(string $csvContent): array
    {
        $lines = self::parseLines($csvContent);

        if ($lines === []) {
            return [];
        }

        $headerIndex = self::findHeaderRowIndex($lines);

        if ($headerIndex === null) {
            throw InvalidBingAdsResponseException::malformedCsv('Could not find header row with expected columns');
        }

        if (!\array_key_exists($headerIndex, $lines)) {
            throw new LogicException('Header index must exist in lines');
        }
        $columnMap = self::buildColumnMap($lines[$headerIndex]);
        $metrics = [];

        if (!\array_key_exists(self::COL_CAMPAIGN_ID, $columnMap)) {
            throw new LogicException('CampaignId must exist in column map');
        }
        $campaignIdIndex = $columnMap[self::COL_CAMPAIGN_ID];

        for ($i = $headerIndex + 1, $iMax = \count($lines); $i < $iMax; $i++) {
            if (!\array_key_exists($i, $lines)) {
                throw new LogicException('Row index must exist in lines');
            }
            $row = $lines[$i];

            if (!self::isDataRow($row, $campaignIdIndex)) {
                continue;
            }

            $metrics[] = self::rowToCampaignMetrics($row, $columnMap, $i + 1);
        }

        return $metrics;
    }

    /**
     * @return list<list<string>>
     *
     * @throws InvalidBingAdsResponseException
     */
    private static function parseLines(string $csvContent): array
    {
        $lines = [];
        $stream = \fopen('php://temp', 'rb+');

        if ($stream === false) {
            throw InvalidBingAdsResponseException::malformedCsv('Failed to create temp stream');
        }

        \fwrite($stream, $csvContent);
        \rewind($stream);

        while (true) {
            $row = \fgetcsv($stream, null, ',', '"', '');

            if ($row === false) {
                break;
            }

            /** @var list<string> $row */
            $lines[] = $row;
        }

        \fclose($stream);

        return $lines;
    }

    /**
     * @param list<string> $row
     */
    private static function isDataRow(array $row, int $campaignIdIndex): bool
    {
        if (!isset($row[$campaignIdIndex])) {
            return false;
        }

        // CampaignId must be numeric (filters out copyright footer, empty rows)
        return \is_numeric($row[$campaignIdIndex]);
    }

    /**
     * @param list<list<string>> $lines
     */
    private static function findHeaderRowIndex(array $lines): ?int
    {
        return \array_find_key($lines, static fn(array $row): bool => \in_array(self::COL_CAMPAIGN_ID, $row, true));
    }

    /**
     * @param list<string> $headerRow
     *
     * @return array<string, int>
     *
     * @throws InvalidBingAdsResponseException
     */
    private static function buildColumnMap(array $headerRow): array
    {
        $columnMap = [];

        foreach ($headerRow as $index => $columnName) {
            $columnMap[$columnName] = $index;
        }

        foreach (self::COLUMNS as $required) {
            if (!isset($columnMap[$required])) {
                throw InvalidBingAdsResponseException::missingColumn($required);
            }
        }

        return $columnMap;
    }

    /**
     * @param list<string> $row
     * @param array<string, int> $columnMap
     *
     * @throws InvalidBingAdsResponseException
     */
    private static function rowToCampaignMetrics(array $row, array $columnMap, int $lineNumber): CampaignMetrics
    {
        $campaignId = self::getRequiredValue($row, $columnMap, self::COL_CAMPAIGN_ID, $lineNumber);
        $campaignName = self::getRequiredValue($row, $columnMap, self::COL_CAMPAIGN_NAME, $lineNumber);
        $timePeriod = self::getRequiredValue($row, $columnMap, self::COL_TIME_PERIOD, $lineNumber);
        $spend = self::getRequiredValue($row, $columnMap, self::COL_SPEND, $lineNumber);
        $clicks = self::getRequiredValue($row, $columnMap, self::COL_CLICKS, $lineNumber);
        $impressions = self::getRequiredValue($row, $columnMap, self::COL_IMPRESSIONS, $lineNumber);
        $conversions = self::getRequiredValue($row, $columnMap, self::COL_CONVERSIONS, $lineNumber);

        if (!\is_numeric($campaignId)) {
            throw InvalidBingAdsResponseException::invalidValue(
                self::COL_CAMPAIGN_ID,
                "Expected numeric, got '{$campaignId}' at line {$lineNumber}",
            );
        }

        $date = self::validateDateFormat($timePeriod, $lineNumber);

        return new CampaignMetrics(
            campaignId: (int) $campaignId,
            campaignName: $campaignName,
            date: $date,
            costInPounds: (float) $spend,
            clicks: (int) $clicks,
            impressions: (int) $impressions,
            conversions: (float) $conversions,
        );
    }

    /**
     * @param list<string> $row
     * @param array<string, int> $columnMap
     *
     * @throws InvalidBingAdsResponseException
     */
    private static function getRequiredValue(array $row, array $columnMap, string $column, int $lineNumber): string
    {
        if (!\array_key_exists($column, $columnMap)) {
            throw new LogicException("Column {$column} must exist in column map");
        }
        $index = $columnMap[$column];

        if (!isset($row[$index])) {
            throw InvalidBingAdsResponseException::invalidValue(
                $column,
                "Missing value at line {$lineNumber}",
            );
        }

        return $row[$index];
    }

    /**
     * @throws InvalidBingAdsResponseException
     */
    private static function validateDateFormat(string $timePeriod, int $lineNumber): string
    {
        if (\preg_match('/^\d{4}-\d{2}-\d{2}$/', $timePeriod) === 1) {
            return $timePeriod;
        }

        throw InvalidBingAdsResponseException::invalidValue(
            self::COL_TIME_PERIOD,
            "Expected YYYY-MM-DD format, got '{$timePeriod}' at line {$lineNumber}. Update transformer to handle this format.",
        );
    }
}
