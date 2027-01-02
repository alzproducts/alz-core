<?php

declare(strict_types=1);

namespace Tests\Advanced\SyncRuns;

use App\Application\Contracts\QuickBooks\QuickBooksAccessTokenCacheInterface;
use App\Application\Contracts\QuickBooks\QuickBooksConnectionRepositoryInterface;
use App\Application\QuickBooks\Results\QuickBooksConnectionDTO;
use App\Domain\Access\ValueObjects\ApiKeyToken;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use DateTimeImmutable;
use LogicException;
use Override;
use SensitiveParameter;

/**
 * The stored connection, and its cached access token, as one worker meets them.
 */
final readonly class TokenStore implements QuickBooksAccessTokenCacheInterface, QuickBooksConnectionRepositoryInterface
{
    public function __construct(private ChunkFate $fate) {}

    #[Override]
    public function get(): ApiKeyToken
    {
        return match ($this->fate) {
            ChunkFate::TokenServiceIsDown => throw new ExternalServiceUnavailableException('QuickBooks'),
            ChunkFate::TokenIsRejected => throw new AuthenticationExpiredException('QuickBooks'),
            ChunkFate::ReachesQuickBooks,
            ChunkFate::QuickBooksIsDown,
            ChunkFate::RunsOutOfTime,
            ChunkFate::NoFreeSlot => new ApiKeyToken('access-token'),
        };
    }

    #[Override]
    public function find(): QuickBooksConnectionDTO
    {
        return new QuickBooksConnectionDTO(new ApiKeyToken('refresh-token'), new DateTimeImmutable('2100-01-01'), null);
    }

    #[Override]
    public function put(#[SensitiveParameter] ApiKeyToken $accessToken, DateTimeImmutable $expiresAt): void
    {
        throw self::unused();
    }

    #[Override]
    public function forget(): void
    {
        throw self::unused();
    }

    #[Override]
    public function save(QuickBooksConnectionDTO $connection): void
    {
        throw self::unused();
    }

    #[Override]
    public function delete(): void
    {
        throw self::unused();
    }

    private static function unused(): LogicException
    {
        return new LogicException('A sync run reads its token and changes none');
    }
}
