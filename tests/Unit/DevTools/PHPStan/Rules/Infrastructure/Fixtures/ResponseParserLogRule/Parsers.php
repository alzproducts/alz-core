<?php

declare(strict_types=1);

namespace App\Infrastructure\RuleFixture;

use Illuminate\Support\Facades\Log;
use Psr\Log\LoggerInterface;

trait FixtureResponseParserTrait
{
    private static function logs(string $error, mixed $data): void
    {
        Log::critical('Parse failed', ['error' => $error, 'response_type' => \get_debug_type($data)]);
        Log::critical('Parse failed', ['error' => $error, 'body' => $data]); // error
        Log::error('Parse failed', ['error' => $error]); // error
    }
}

final readonly class FixtureClient
{
    use FixtureResponseParserTrait;

    public function __construct(private LoggerInterface $logger) {}

    /**
     * @param array<string, mixed> $data
     */
    public function send(array $data): void
    {
        $this->logger->warning('Skipped', ['ids' => $data]);
        $this->logger->critical('Parse failed', ['raw_response' => $data]); // error
        $this->logger->error('Request refused', ['response' => $data]); // error
        $this->logger->error('Request refused', ['response_message' => 'Bad SKU', 'response_type' => 'array']);
    }
}
