<?php

declare(strict_types=1);

namespace Tests\Advanced\CallTracking;

use Closure;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\Advanced\Runner\AbstractPropertyTestCase;
use Tests\Advanced\Runner\WholeNumber;

/**
 * The rule: a tracking number is shown to at most one visitor within the attribution window, which runs from the last time the
 * visitor was shown it, and a visitor who comes back inside it keeps their number and visit.
 *
 * Left out: a new visit made while every pool number is live. The use case then shares a number, and no document says which
 * one. Also left out: two requests at the same moment, which only the database's row locks keep apart.
 *
 * @phpstan-import-type Request from RequestList
 */
#[CoversNothing]
final class TrackingNumberProperties extends AbstractPropertyTestCase
{
    private const int LARGEST_POOL = 4;

    private const int LATEST_COUNTER_START = 20;

    #[Test]
    public function a_live_number_is_not_given_to_another_visitor_while_one_is_free(): void
    {
        $this->checkHistories(static function (CallNumberHistory $history): void {
            self::assertSame([], $history->liveNumbersGivenToAnother, \implode(\PHP_EOL, $history->liveNumbersGivenToAnother));
        });
    }

    #[Test]
    public function a_returning_click_id_keeps_its_number_and_visit(): void
    {
        $this->checkHistories(static function (CallNumberHistory $history): void {
            self::assertSame([], $history->returnsToAnotherVisit, \implode(\PHP_EOL, $history->returnsToAnotherVisit));
        });
    }

    #[Test]
    public function a_returning_click_id_adds_no_visit(): void
    {
        $this->checkHistories(static function (CallNumberHistory $history): void {
            self::assertSame([], $history->returnsThatAddedAVisit, \implode(\PHP_EOL, $history->returnsThatAddedAVisit));
        });
    }

    #[Test]
    public function a_returning_visit_stays_live_from_its_last_request(): void
    {
        $this->checkHistories(static function (CallNumberHistory $history): void {
            self::assertSame([], $history->numbersTakenAfterAReturn, \implode(\PHP_EOL, $history->numbersTakenAfterAReturn));
        });
    }

    /**
     * @param Closure(CallNumberHistory): void $rule
     */
    private function checkHistories(Closure $rule): void
    {
        $this->property(
            static function (int $poolSize, int $visitors, int $windowHours, int $counter, array $requests) use ($rule): void {
                $history = new CallNumberHistory($poolSize, $visitors, $windowHours, $counter);
                /** @var list<Request> $requests */
                $history->play($requests);

                $rule($history);
            },
            WholeNumber::between(1, self::LARGEST_POOL),
            WholeNumber::between(1, RequestList::MOST_VISITORS),
            WholeNumber::between(1, CallNumberHistory::LONGEST_WINDOW),
            WholeNumber::between(0, self::LATEST_COUNTER_START),
            new RequestList(),
        );
    }
}
