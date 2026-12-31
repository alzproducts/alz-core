<?php

declare(strict_types=1);

namespace Tests\Advanced\QuickBooksTokens;

use App\Application\QuickBooks\Services\QuickBooksTokenService;
use App\Application\QuickBooks\UseCases\DisconnectQuickBooksUseCase;
use App\Application\QuickBooks\UseCases\UpdateQuickBooksConnectionTokenUseCase;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\LockAcquisitionException;
use App\Infrastructure\QuickBooks\CacheQuickBooksAccessTokenCache;
use App\Infrastructure\QuickBooks\QuickBooksConfig;
use App\Infrastructure\QuickBooks\QuickBooksEnvironment;
use Carbon\CarbonImmutable;
use Psr\Log\NullLogger;

/**
 * Connects, refreshes, disconnects and requests for a token, played through the real services against an Intuit in memory. Each
 * list holds the calls that broke one rule.
 *
 * @phpstan-import-type Call from StepList
 * @phpstan-import-type Step from StepList
 */
final class TokenHistory
{
    /** @var list<string> */
    public private(set) array $staleTokensLeftAtRelease = [];

    /** @var list<string> */
    public private(set) array $tokensOfNoLiveConnection = [];

    /** @var list<string> */
    public private(set) array $refreshesDespiteCachedToken = [];

    /** @var list<string> */
    public private(set) array $weeklyRefreshesNotSentOnce = [];

    /** @var list<string> */
    public private(set) array $missedLocksWithAnEffect = [];

    /** @var list<string> */
    public private(set) array $healthyRequestsRefused = [];

    public readonly InMemoryIntuit $intuit;

    private readonly RunningCalls $calls;

    private readonly InMemoryConnection $connection;

    private readonly TokenCache $cache;

    private readonly TokenLock $lock;

    private readonly QuickBooksTokenService $tokens;

    private readonly UpdateQuickBooksConnectionTokenUseCase $weeklyRefresh;

    private readonly DisconnectQuickBooksUseCase $disconnect;

    public function __construct()
    {
        $logger = new NullLogger();
        $this->calls = new RunningCalls();
        $this->intuit = new InMemoryIntuit($this->calls);
        $this->connection = new InMemoryConnection($this->calls);
        $this->cache = new TokenCache($this->calls);
        $this->lock = new TokenLock($this->calls, $this->noteStoreBeforeLock(...), $this->noteWhatIsStored(...), $this->checkRelease(...));
        $this->tokens = new QuickBooksTokenService(
            $this->intuit,
            $this->connection,
            new CacheQuickBooksAccessTokenCache($this->cache, self::config(), $logger),
            $this->lock,
            $logger,
        );
        $this->weeklyRefresh = new UpdateQuickBooksConnectionTokenUseCase($this->connection, $this->tokens, $logger);
        $this->disconnect = new DisconnectQuickBooksUseCase($this->intuit, $this->connection, $this->tokens, $this->lock, $logger);
    }

    /**
     * @param list<Step> $steps
     */
    public function play(array $steps): void
    {
        foreach ($steps as $step) {
            CarbonImmutable::setTestNow(CarbonImmutable::now()->addMinutes($step['wait']));

            $meanwhile = $step['meanwhile'];
            $this->lock->holdFor($meanwhile === null ? null : fn() => $this->make($meanwhile));
            $this->make($step['call']);
            $this->lock->holdFor(null);
        }
    }

    /**
     * @param Call $planned
     */
    private function make(array $planned): void
    {
        $fault = $planned['fault'] === null ? null : StepFault::from($planned['fault']);
        $call = new RunningCall(TokenAction::from($planned['action']), $fault);
        $this->calls->begin($call);
        $this->noteWhatIsStored();

        try {
            $token = $this->answerTo($call->action);
        } catch (AuthenticationExpiredException|ExternalServiceUnavailableException|LockAcquisitionException|DatabaseOperationFailedException) {
            $token = null;
        }

        $this->check($call, $token);
        $this->calls->end();
    }

    private function answerTo(TokenAction $action): ?string
    {
        if ($action === TokenAction::AskForToken) {
            return $this->tokens->accessToken()->value;
        }

        match ($action) {
            TokenAction::Connect => $this->tokens->connectWithCode('code'),
            TokenAction::WeeklyRefresh => $this->weeklyRefresh->execute(),
            TokenAction::Disconnect => $this->disconnect(force: false),
            TokenAction::ForcedDisconnect => $this->disconnect(force: true),
        };

        return null;
    }

    private function disconnect(bool $force): void
    {
        $this->disconnect->execute($force, dryRun: false);
    }

    private function noteStoreBeforeLock(): void
    {
        $this->calls->current()->noteStoreBeforeLock($this->storedRefreshToken());
    }

    private function noteWhatIsStored(): void
    {
        $this->calls->current()->noteStores($this->cache->holdsToken(), $this->storedRefreshToken());
    }

    private function checkRelease(): void
    {
        $stored = $this->storedRefreshToken();
        if ($stored !== null && ! $this->intuit->mayStayStored($stored)) {
            $this->staleTokensLeftAtRelease[] = "{$this->calls->current()->action->value} released the lock with {$stored} still stored";
        }
    }

    private function check(RunningCall $call, ?string $token): void
    {
        if ($call->action === TokenAction::AskForToken) {
            $this->checkRequestForToken($call, $token);
        }
        if ($call->action === TokenAction::WeeklyRefresh) {
            $this->checkWeeklyRefresh($call);
        }
        $changedStore = $call->changedStoreBeforeLock || $this->storedRefreshToken() !== $call->storedRefreshToken;
        if ($call->meets(StepFault::LockMissed) && ($call->requests > 0 || $changedStore)) {
            $this->missedLocksWithAnEffect[] = "{$call->action->value} sent {$call->requests} requests without the lock, and "
                . ($changedStore ? 'changed' : 'kept') . ' the stored token';
        }
    }

    private function checkRequestForToken(RunningCall $call, ?string $token): void
    {
        $stored = $this->storedRefreshToken();
        if ($token !== null && ($stored === null || ! $this->intuit->isLiveUnder($token, $stored))) {
            $this->tokensOfNoLiveConnection[] = "{$token} was handed out while the stored connection was " . ($stored ?? 'none');
        }
        if ($call->foundTokenCached && $call->requests > 0) {
            $this->refreshesDespiteCachedToken[] = "A request for a token sent {$call->requests} requests with one cached";
        }
        if ($token === null && $call->fault === null && $stored !== null && $this->intuit->accepts($stored)) {
            $this->healthyRequestsRefused[] = "A request for a token got none with {$stored} stored and nothing wrong";
        }
    }

    private function checkWeeklyRefresh(RunningCall $call): void
    {
        $expected = $call->storedRefreshToken === null || $call->meets(StepFault::LockMissed) ? 0 : 1;
        if ($call->refreshes !== $expected || $call->requests !== $expected) {
            $this->weeklyRefreshesNotSentOnce[] = "A weekly refresh sent {$call->refreshes} refreshes in {$call->requests} requests, not {$expected}";
        }
    }

    private function storedRefreshToken(): ?string
    {
        return $this->connection->stored?->refreshToken->value;
    }

    private static function config(): QuickBooksConfig
    {
        return new QuickBooksConfig(QuickBooksEnvironment::Sandbox, 'client', 'secret', 'https://alz.example/callback', 'realm');
    }
}
