<?php

declare(strict_types=1);

namespace Tests\Advanced\VariantSkus;

use Override;
use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;
use Stringable;

/**
 * Keeps what is logged at critical level, the level staff are told about.
 */
final class CriticalLog extends AbstractLogger
{
    /** @var list<string> */
    private array $entries = [];

    /**
     * @param mixed        $level
     * @param array<mixed> $context
     */
    #[Override]
    public function log($level, string|Stringable $message, array $context = []): void
    {
        if ($level === LogLevel::CRITICAL) {
            $this->entries[] = $message . ' ' . \json_encode($context, JSON_THROW_ON_ERROR);
        }
    }

    public function names(string $id): bool
    {
        return \array_any($this->entries, static fn(string $entry): bool => \str_contains($entry, $id));
    }
}
