<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks;

use DateMalformedStringException;
use DateTimeImmutable;
use InvalidArgumentException;

final readonly class LinnworksSession
{
    private const int DEFAULT_TTL_SECONDS = 24 * 60 * 60;

    /**
     * @param string $token
     * @param string $serverUrl
     * @param DateTimeImmutable $expiresAt
     *
     * @throws InvalidArgumentException
     */
    public function __construct(
        public string $token,
        public string $serverUrl,
        public DateTimeImmutable $expiresAt,
    ) {
        if ($token === '') {
            throw new InvalidArgumentException('Session token cannot be empty');
        }

        if ($serverUrl === '') {
            throw new InvalidArgumentException('Server URL cannot be empty');
        }
    }

    public function isExpired(): bool
    {
        return new DateTimeImmutable() >= $this->expiresAt;
    }

    /**
     * @param array<string, mixed> $response
     * @param int $ttlBuffer
     *
     * @throws InvalidArgumentException|DateMalformedStringException
     */
    public static function fromAuthResponse(array $response, int $ttlBuffer): self
    {
        $token = self::requireStringField($response, 'Token');
        $server = self::requireStringField($response, 'Server');

        $ttl = $response['TTL'] ?? null;
        $ttl = \is_int($ttl) ? $ttl : self::DEFAULT_TTL_SECONDS;

        $effectiveTtl = \max(1, $ttl - $ttlBuffer);
        $expiresAt = new DateTimeImmutable()->modify("+{$effectiveTtl} seconds");

        return new self(token: $token, serverUrl: $server, expiresAt: $expiresAt);
    }

    /**
     * @param array<string, mixed> $response
     */
    private static function requireStringField(array $response, string $key): string
    {
        $value = $response[$key] ?? null;

        if (!\is_string($value) || ($value === '')) {
            throw new InvalidArgumentException("Auth response missing valid {$key}");
        }

        return $value;
    }
}
