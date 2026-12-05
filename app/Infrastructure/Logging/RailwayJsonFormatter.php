<?php

declare(strict_types=1);

namespace App\Infrastructure\Logging;

use Monolog\Formatter\JsonFormatter;
use Monolog\Level;
use Monolog\LogRecord;
use Override;
use RuntimeException;

/**
 * @see https://docs.railway.com/guides/logs
 */
final class RailwayJsonFormatter extends JsonFormatter
{
    /**
     * @var array<int, string>
     */
    private const array LEVEL_MAP = [
        Level::Debug->value => 'debug',
        Level::Info->value => 'info',
        Level::Notice->value => 'info',
        Level::Warning->value => 'warn',
        Level::Error->value => 'error',
        Level::Critical->value => 'error',
        Level::Alert->value => 'error',
        Level::Emergency->value => 'error',
    ];

    /**
     * @throws RuntimeException
     */
    #[Override]
    public function format(LogRecord $record): string
    {
        $normalized = $this->normalizeRecord($record);

        $normalized['level'] = self::LEVEL_MAP[$record->level->value];

        unset($normalized['level_name']);

        return $this->toJson($normalized) . "\n";
    }
}
