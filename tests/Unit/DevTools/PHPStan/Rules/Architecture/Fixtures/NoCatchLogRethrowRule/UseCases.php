<?php

declare(strict_types=1);

namespace App\Application\RuleFixture;

use LogicException;
use Psr\Log\LoggerInterface;
use RuntimeException;

final readonly class SendOrdersUseCase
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
        } catch (LogicException $e) {
            throw $e;
        } catch (RuntimeException $e) {
            throw new LogicException('Send failed', 0, $e);
        }
    }

    public function cleanUp(): void
    {
        try {
            $this->call();
        } catch (RuntimeException $e) {
            $this->logger->error('Send failed', ['exception' => $e]);
            $this->call();

            throw $e;
        }
    }

    public function alert(): void
    {
        try {
            $this->call();
        } catch (RuntimeException $e) {
            $this->logger->critical('Reconnect the shop', ['exception' => $e]);

            throw $e;
        }
    }

    private function call(): void {}
}
