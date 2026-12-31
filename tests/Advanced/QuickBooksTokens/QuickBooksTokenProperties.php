<?php

declare(strict_types=1);

namespace Tests\Advanced\QuickBooksTokens;

use Carbon\CarbonImmutable;
use Closure;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\Advanced\Runner\AbstractPropertyTestCase;

/**
 * The rule: Intuit spends a refresh token on use, so every refresh runs under the lock, sends the token stored last, stores
 * the next before the lock is released, and is skipped while an access token is cached; a cached access token does not outlive its connection.
 *
 * Left out: the refresh after a rotation whose answer or save was lost, a loss the design accepts until someone reconnects. Also
 * left out: a known bug, named in TokenCache, and whether a token stays usable after a disconnect that revoked the grant and then
 * failed, which no document says.
 *
 * @phpstan-import-type Step from StepList
 */
#[CoversNothing]
final class QuickBooksTokenProperties extends AbstractPropertyTestCase
{
    #[Override]
    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    #[Test]
    public function a_spent_refresh_token_is_never_sent(): void
    {
        $this->checkHistories(static fn(TokenHistory $history): array => [...$history->intuit->spentTokensSent, ...$history->staleTokensLeftAtRelease]);
    }

    #[Test]
    public function an_access_token_always_belongs_to_the_live_connection(): void
    {
        $this->checkHistories(static fn(TokenHistory $history): array => $history->tokensOfNoLiveConnection);
    }

    #[Test]
    public function a_cached_access_token_saves_a_refresh(): void
    {
        $this->checkHistories(static fn(TokenHistory $history): array => $history->refreshesDespiteCachedToken);
    }

    #[Test]
    public function the_weekly_refresh_always_sends_one_request(): void
    {
        $this->checkHistories(static fn(TokenHistory $history): array => $history->weeklyRefreshesNotSentOnce);
    }

    #[Test]
    public function a_missed_lock_sends_nothing_and_changes_nothing(): void
    {
        $this->checkHistories(static fn(TokenHistory $history): array => $history->missedLocksWithAnEffect);
    }

    #[Test]
    public function a_working_connection_always_gives_an_access_token(): void
    {
        $this->checkHistories(static fn(TokenHistory $history): array => $history->healthyRequestsRefused);
    }

    /**
     * @param Closure(TokenHistory): list<string> $brokenRules
     */
    private function checkHistories(Closure $brokenRules): void
    {
        $this->property(
            static function (array $steps) use ($brokenRules): void {
                CarbonImmutable::setTestNow('2026-11-18T10:00:00+00:00');
                $history = new TokenHistory();
                /** @var list<Step> $steps */
                $history->play($steps);

                self::assertSame([], $brokenRules($history), \implode(\PHP_EOL, $brokenRules($history)));
            },
            new StepList(),
        );
    }
}
