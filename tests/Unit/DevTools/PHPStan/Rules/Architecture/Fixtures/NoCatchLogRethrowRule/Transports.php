<?php

declare(strict_types=1);

namespace App\Infrastructure\RuleFixture;

use LogicException;
use Psr\Log\LoggerInterface;
use RuntimeException;

final readonly class OrdersTransport
{
    public function __construct(private LoggerInterface $logger) {}

    public function logAndRethrow(): void
    {
        try {
            $this->call();
        } catch (RuntimeException $e) { // error
            $this->logger->error('Send failed', ['exception' => $e]);

            throw $e;
        }
    }

    public function passThrough(): void
    {
        try {
            $this->call();
        } catch (RuntimeException $e) {
            throw $e;
        }
    }

    public function translate(): void
    {
        try {
            $this->call();
        } catch (RuntimeException $e) {
            $this->logger->error('Send failed', ['exception' => $e]);

            throw new LogicException('Send failed', 0, $e);
        }
    }

    public function alert(): void
    {
        try {
            $this->call();
        } catch (RuntimeException $e) { // error
            $this->logger->critical('Send failed', ['exception' => $e]);

            throw $e;
        }
    }

    private function call(): void {}
}

final readonly class LoggingOrdersTransport
{
    public function __construct(private LoggerInterface $logger) {}

    public function logAndRethrow(): void
    {
        try {
            $this->call();
        } catch (RuntimeException $e) {
            $this->logger->error('Send failed', ['exception' => $e]);

            throw $e;
        }
    }

    private function call(): void {}
}
