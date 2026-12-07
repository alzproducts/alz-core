<?php

declare(strict_types=1);

namespace App\Infrastructure\BingAds;

use RuntimeException;
use ZipArchive;

/**
 * Bing report downloads are a ZIP holding one CSV.
 */
final class BingAdsReportArchive
{
    /**
     * @throws RuntimeException
     */
    public static function extractCsv(string $zipContent): string
    {
        // ZipArchive requires file path, can't read from string directly
        $tempFile = \tempnam(\sys_get_temp_dir(), 'bing_report_');

        if ($tempFile === false) {
            throw new RuntimeException('Failed to create temporary file');
        }

        try {
            if (\file_put_contents($tempFile, $zipContent) === false) {
                throw new RuntimeException('Failed to write ZIP content');
            }

            return self::readFirstCsv($tempFile);
        } finally {
            \unlink($tempFile);
        }
    }

    /**
     * @throws RuntimeException
     */
    private static function readFirstCsv(string $path): string
    {
        $zip = new ZipArchive();
        $result = $zip->open($path);

        if ($result !== true) {
            throw new RuntimeException("Failed to open ZIP (error: {$result})");
        }

        try {
            return self::firstCsvIn($zip);
        } finally {
            $zip->close();
        }
    }

    /**
     * @throws RuntimeException
     */
    private static function firstCsvIn(ZipArchive $zip): string
    {
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $filename = $zip->getNameIndex($i);

            if ($filename !== false && \str_ends_with(\mb_strtolower($filename), '.csv')) {
                $csv = $zip->getFromName($filename);

                return $csv === false ? throw new RuntimeException("Failed to read CSV: {$filename}") : $csv;
            }
        }

        throw new RuntimeException('No CSV file found in ZIP');
    }
}
