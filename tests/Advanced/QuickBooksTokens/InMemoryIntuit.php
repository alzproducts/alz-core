<?php

declare(strict_types=1);

namespace Tests\Advanced\QuickBooksTokens;

use App\Application\Contracts\QuickBooks\QuickBooksOAuthClientInterface;
use App\Application\QuickBooks\Results\QuickBooksConnectionDTO;
use App\Application\QuickBooks\Results\QuickBooksTokenGrantDTO;
use App\Domain\Access\ValueObjects\ApiKeyToken;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use Carbon\CarbonImmutable;
use LogicException;
use SensitiveParameter;

/**
 * Intuit's side: every consent starts a grant, every refresh spends the grant's refresh token and issues the next, and a revoked
 * grant is refused. It is also the model, as it alone knows which tokens are the newest and until when an access token lives.
 */
final class InMemoryIntuit implements QuickBooksOAuthClientInterface
{
    private const int ACCESS_TOKEN_MINUTES = 60;

    private const int REFRESH_TOKEN_DAYS = 100;

    private const string SERVICE_NAME = 'QuickBooks';

    /** @var list<string> refresh tokens sent although Intuit had issued a newer one that alz-core was able to store */
    public private(set) array $spentTokensSent = [];

    /** The refresh token issued last, whichever grant it belongs to. */
    private ?string $newestRefreshToken = null;

    /** The newest refresh token never reached the connection row: its answer or its save was lost. */
    private bool $newestWasLost = false;

    private int $issued = 0;

    private int $grants = 0;

    /** @var array<string, int> refresh token => its grant */
    private array $grantOfRefreshToken = [];

    /** @var array<string, array{grant: int, expiresAt: CarbonImmutable}> */
    private array $accessTokens = [];

    /** @var array<int, string> grant => its one unspent refresh token */
    private array $unspent = [];

    /** @var array<int, bool> grant => alz-core had to delete the connection, and nothing stopped it */
    private array $disconnected = [];

    public function __construct(private readonly RunningCalls $calls) {}

    public function authorizationUrl(string $state): string
    {
        return 'https://intuit.example/connect?state=' . $state;
    }

    public function expectedRealmId(): string
    {
        return 'realm';
    }

    public function exchangeCode(#[SensitiveParameter] string $code): QuickBooksTokenGrantDTO
    {
        $this->receive();

        return $this->issue(++$this->grants);
    }

    public function refresh(#[SensitiveParameter] ApiKeyToken $refreshToken): QuickBooksTokenGrantDTO
    {
        $this->recordSpentToken($refreshToken->value);
        $this->calls->current()->countRefresh();
        $this->receive();

        return $this->issue($this->unspentGrantOf($refreshToken->value));
    }

    public function revoke(#[SensitiveParameter] ApiKeyToken $refreshToken): void
    {
        $this->recordSpentToken($refreshToken->value);
        if ($this->calls->current()->action === TokenAction::ForcedDisconnect) {
            $this->noteDisconnect($this->grantOf($refreshToken->value));
        }

        $this->receive();
        $grant = $this->unspentGrantOf($refreshToken->value);
        unset($this->unspent[$grant]);
        $this->answer();
        $this->noteDisconnect($grant);
    }

    /**
     * Whether another call may read this token from the connection row: it is the newest that could be stored, and its grant was not
     * disconnected.
     */
    public function mayStayStored(string $refreshToken): bool
    {
        return ($this->newestWasLost || $refreshToken === $this->newestRefreshToken)
            && ! ($this->disconnected[$this->grantOf($refreshToken)] ?? false);
    }

    /**
     * Whether a refresh with the stored token must work: it is the newest and its grant is not revoked.
     */
    public function accepts(string $refreshToken): bool
    {
        return ! $this->newestWasLost && $refreshToken === $this->newestRefreshToken && \in_array($refreshToken, $this->unspent, true);
    }

    public function isLiveUnder(string $accessToken, string $refreshToken): bool
    {
        $issued = $this->accessTokens[$accessToken] ?? null;

        return $issued !== null
            && $issued['grant'] === ($this->grantOfRefreshToken[$refreshToken] ?? null)
            && ! ($this->disconnected[$issued['grant']] ?? false)
            && $issued['expiresAt'] > CarbonImmutable::now();
    }

    private function grantOf(string $refreshToken): int
    {
        return $this->grantOfRefreshToken[$refreshToken] ?? throw new LogicException("Intuit never issued {$refreshToken}");
    }

    private function noteDisconnect(int $grant): void
    {
        $this->disconnected[$grant] = ! $this->calls->current()->meets(StepFault::ConnectionNotStored);
    }

    private function recordSpentToken(string $sent): void
    {
        if (! $this->newestWasLost && $sent !== $this->newestRefreshToken) {
            $this->spentTokensSent[] = "{$this->calls->current()->action->value} sent {$sent} after Intuit issued " . ($this->newestRefreshToken ?? 'none');
        }
    }

    private function receive(): void
    {
        $this->calls->current()->countRequest();
        if ($this->calls->current()->meets(StepFault::IntuitDown)) {
            throw new ExternalServiceUnavailableException(self::SERVICE_NAME);
        }
    }

    private function unspentGrantOf(string $refreshToken): int
    {
        $grant = \array_search($refreshToken, $this->unspent, true);

        return $grant === false ? throw new AuthenticationExpiredException(self::SERVICE_NAME, 'invalid_grant') : $grant;
    }

    private function issue(int $grant): QuickBooksTokenGrantDTO
    {
        ++$this->issued;
        $refreshToken = "refresh-{$this->issued}";
        $accessToken = "access-{$this->issued}";
        $accessTokenExpiresAt = CarbonImmutable::now()->addMinutes(self::ACCESS_TOKEN_MINUTES);

        $this->newestRefreshToken = $refreshToken;
        $this->newestWasLost = $this->calls->current()->fault?->losesTheNewestRefreshToken() ?? false;
        $this->unspent[$grant] = $refreshToken;
        $this->grantOfRefreshToken[$refreshToken] = $grant;
        $this->accessTokens[$accessToken] = ['grant' => $grant, 'expiresAt' => $accessTokenExpiresAt];
        $this->answer();

        return new QuickBooksTokenGrantDTO(
            accessToken: new ApiKeyToken($accessToken),
            accessTokenExpiresAt: $accessTokenExpiresAt,
            connection: new QuickBooksConnectionDTO(
                refreshToken: new ApiKeyToken($refreshToken),
                refreshTokenExpiresAt: CarbonImmutable::now()->addDays(self::REFRESH_TOKEN_DAYS),
                refreshTokenHardExpiresAt: null,
            ),
        );
    }

    private function answer(): void
    {
        if ($this->calls->current()->meets(StepFault::AnswerLost)) {
            throw new ExternalServiceUnavailableException(self::SERVICE_NAME);
        }
    }
}
