<?php

declare(strict_types=1);

namespace App\Infrastructure\HelpScout;

use App\Domain\Exceptions\InvalidConfigurationException;
use InvalidArgumentException;

final readonly class HelpScoutConfig
{
    public const string BASE_URL = 'https://api.helpscout.net/v2';

    private const int DEFAULT_TIMEOUT_SECONDS = 30;

    private const int MAX_TIMEOUT_SECONDS = 120;

    private const int DEFAULT_RETRY_ATTEMPTS = 3;

    private const int MAX_RETRY_ATTEMPTS = 10;

    /**
     * @param array<string, int> $mailboxes
     *
     * @throws InvalidConfigurationException
     * @throws InvalidArgumentException
     */
    public function __construct(
        public array $mailboxes,
        public int $timeoutSeconds = self::DEFAULT_TIMEOUT_SECONDS,
        public int $retryAttempts = self::DEFAULT_RETRY_ATTEMPTS,
    ) {
        self::validateMailboxes($mailboxes);
        self::validateTimeout($timeoutSeconds);
        self::validateRetryAttempts($retryAttempts);
    }

    /**
     * @param array<string, int> $mailboxes
     *
     * @throws InvalidConfigurationException
     * @throws InvalidArgumentException
     */
    private static function validateMailboxes(array $mailboxes): void
    {
        if ($mailboxes === []) {
            throw new InvalidConfigurationException('helpscout.mailboxes', 'At least one HelpScout mailbox must be configured');
        }

        foreach ($mailboxes as $name => $id) {
            if ($name === '') {
                throw new InvalidArgumentException('Mailbox name must be a non-empty string');
            }

            if ($id <= 0) {
                throw new InvalidArgumentException(
                    \sprintf("Mailbox '%s' ID must be a positive integer, got %d", $name, $id),
                );
            }
        }
    }

    private static function validateTimeout(int $timeoutSeconds): void
    {
        if (($timeoutSeconds < 1) || ($timeoutSeconds > self::MAX_TIMEOUT_SECONDS)) {
            throw new InvalidArgumentException(
                \sprintf('Timeout must be between 1-%d seconds, got %d', self::MAX_TIMEOUT_SECONDS, $timeoutSeconds),
            );
        }
    }

    private static function validateRetryAttempts(int $retryAttempts): void
    {
        if (($retryAttempts < 1) || ($retryAttempts > self::MAX_RETRY_ATTEMPTS)) {
            throw new InvalidArgumentException(
                \sprintf('Retry attempts must be between 1-%d, got %d', self::MAX_RETRY_ATTEMPTS, $retryAttempts),
            );
        }
    }

    /**
     * @throws InvalidArgumentException
     */
    public function getMailboxId(string $name): int
    {
        if (!isset($this->mailboxes[$name])) {
            throw new InvalidArgumentException(
                \sprintf(
                    "Mailbox '%s' not configured. Available: %s",
                    $name,
                    \implode(', ', \array_keys($this->mailboxes)),
                ),
            );
        }

        return $this->mailboxes[$name];
    }

}
