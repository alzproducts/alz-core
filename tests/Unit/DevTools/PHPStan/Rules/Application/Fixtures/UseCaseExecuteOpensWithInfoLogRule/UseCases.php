<?php

declare(strict_types=1);

namespace App\Application\RuleFixture\UseCases;

use Psr\Log\LoggerInterface;

final readonly class LoggingFirstUseCase
{
    public function __construct(private LoggerInterface $logger) {}

    public function execute(int $id): void
    {
        $this->logger->info('Running', ['id' => $id]);
    }
}

final readonly class GuardFirstUseCase
{
    public function __construct(private LoggerInterface $logger) {}

    public function execute(int $id): void // error
    {
        if ($id === 0) {
            return;
        }

        $this->logger->info('Running', ['id' => $id]);
    }
}

final readonly class NotAUseCaseService
{
    public function execute(): int
    {
        return 1;
    }
}
