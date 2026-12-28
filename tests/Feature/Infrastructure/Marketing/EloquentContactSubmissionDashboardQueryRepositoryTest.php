<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Marketing;

use App\Application\Contracts\ContactSubmission\ContactSubmissionDashboardQueryRepositoryInterface;
use App\Domain\ContactSubmission\Enums\ActionStatus;
use App\Domain\ContactSubmission\Enums\ContactSubmissionView;
use App\Domain\ContactSubmission\Enums\PotentialConversionSource;
use App\Domain\Shared\Pagination\ValueObjects\PageRequest;
use App\Infrastructure\Marketing\Models\PotentialConversionAnnotationModel;
use App\Infrastructure\Marketing\Queries\ContactSubmissionDashboardQuery;
use App\Infrastructure\Marketing\Repositories\EloquentContactSubmissionDashboardQueryRepository;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(EloquentContactSubmissionDashboardQueryRepository::class)]
#[CoversClass(ContactSubmissionDashboardQuery::class)]
final class EloquentContactSubmissionDashboardQueryRepositoryTest extends TestCase
{
    use DatabaseTransactions;
    use InsertsPotentialConversions;

    private const string DISMISSED_STAGE = 'dismissed';

    #[Test]
    public function every_status_combination_has_one_stage(): void
    {
        $statuses = [null, ...ActionStatus::cases()];
        $combinations = [];
        foreach (PotentialConversionSource::cases() as $source) {
            foreach ($statuses as $lead) {
                foreach ($source === PotentialConversionSource::Form ? $statuses : [null] as $quote) {
                    foreach ([null, true, false] as $isPotentialQuote) {
                        foreach ([false, true] as $dismissed) {
                            $id = $this->insertLead($source, $lead, $quote, $isPotentialQuote, $dismissed);
                            $combinations[$id] = \json_encode([$source, $lead, $quote, $isPotentialQuote, $dismissed], \JSON_THROW_ON_ERROR);
                        }
                    }
                }
            }
        }

        $stages = DB::table('marketing.potential_conversions_view')
            ->whereIn('id', \array_keys($combinations))
            ->pluck('stage', 'id');
        $tabIds = \array_map($this->idsInTab(...), ContactSubmissionView::cases());

        self::assertCount(180, $combinations);
        self::assertCount(180, $stages);
        foreach ($combinations as $id => $combination) {
            $tabs = [];
            foreach (ContactSubmissionView::cases() as $index => $view) {
                if (\in_array($id, $tabIds[$index], true)) {
                    $tabs[] = $view->value;
                }
            }

            self::assertSame($tabs === [] ? [self::DISMISSED_STAGE] : $tabs, [$stages[$id]], $combination);
        }
    }

    #[Test]
    #[DataProvider('sendingStatuses')]
    public function triage_lists_leads_still_being_sent(ActionStatus $sending): void
    {
        $this->assertOnlyInTab(ContactSubmissionView::Triage, $this->insertLead(lead: $sending, isPotentialQuote: true));
        $this->assertOnlyInTab(ContactSubmissionView::Triage, $this->insertLead(PotentialConversionSource::Call, $sending));
    }

    #[Test]
    public function awaiting_quote_lists_sent_leads_with_no_quote_answer(): void
    {
        $this->assertOnlyInTab(ContactSubmissionView::AwaitingQuote, $this->insertLead(lead: ActionStatus::Completed));
    }

    #[Test]
    #[DataProvider('sendingStatuses')]
    public function awaiting_quote_lists_quotes_still_being_sent(ActionStatus $sending): void
    {
        $id = $this->insertLead(lead: ActionStatus::Completed, quote: $sending, isPotentialQuote: true);

        $this->assertOnlyInTab(ContactSubmissionView::AwaitingQuote, $id);
    }

    #[Test]
    #[DataProvider('quoteAnswers')]
    public function completed_lists_sent_call_leads_with_no_quote_answer(?bool $isPotentialQuote): void
    {
        $id = $this->insertLead(PotentialConversionSource::Call, ActionStatus::Completed, isPotentialQuote: $isPotentialQuote);

        $this->assertOnlyInTab(ContactSubmissionView::Completed, $id);
    }

    #[Test]
    public function completed_lists_sent_leads_that_expect_no_quote(): void
    {
        $id = $this->insertLead(lead: ActionStatus::Completed, isPotentialQuote: false);

        $this->assertOnlyInTab(ContactSubmissionView::Completed, $id);
    }

    #[Test]
    public function failed_lead_with_completed_quote_shows_only_in_failed(): void
    {
        $id = $this->insertLead(lead: ActionStatus::Failed, quote: ActionStatus::Completed, isPotentialQuote: true);

        $this->assertOnlyInTab(ContactSubmissionView::Failed, $id);
    }

    #[Test]
    public function dismissed_leads_stay_out_of_the_tabs(): void
    {
        $dismissed = $this->insertLead(dismissed: true);
        $dismissedCall = $this->insertLead(PotentialConversionSource::Call, dismissed: true);
        $sentAfterDismissal = $this->insertLead(lead: ActionStatus::Completed, isPotentialQuote: true, dismissed: true);

        self::assertSame([], $this->tabsShowing($dismissed));
        self::assertSame([], $this->tabsShowing($dismissedCall));
        $this->assertOnlyInTab(ContactSubmissionView::AwaitingQuote, $sentAfterDismissal);
    }

    #[Test]
    #[DataProvider('everyQuoteAnswer')]
    public function a_dismissed_call_stays_hidden_when_another_call_on_its_visit_is_sent(?bool $isPotentialQuote): void
    {
        $sentCall = $this->insertLead(PotentialConversionSource::Call, ActionStatus::Completed, isPotentialQuote: false);
        $dismissedCall = $this->insertSecondCallOnVisitOf($sentCall);
        PotentialConversionAnnotationModel::query()->insert([
            'source_id' => $dismissedCall,
            'is_potential_quote' => $isPotentialQuote,
            'dismissed_at' => CarbonImmutable::now(),
        ]);

        self::assertSame([], $this->tabsShowing($dismissedCall));
        $this->assertOnlyInTab(ContactSubmissionView::Completed, $sentCall);
    }

    #[Test]
    public function a_call_sent_after_dismissal_by_an_older_action_that_names_no_call_shows_its_send_status(): void
    {
        $id = $this->insertLead(PotentialConversionSource::Call, ActionStatus::Completed, isPotentialQuote: false, dismissed: true);
        DB::table('customer_service.call_tracking_actions')->where('call_tracking_call_id', $id)->update(['call_tracking_call_id' => null]);

        $this->assertOnlyInTab(ContactSubmissionView::Completed, $id);
    }

    /**
     * @return iterable<string, array{bool|null}>
     */
    public static function everyQuoteAnswer(): iterable
    {
        yield 'no answer' => [null];
        yield 'potential quote' => [true];
        yield 'no quote expected' => [false];
    }

    /**
     * @return iterable<string, array{ActionStatus}>
     */
    public static function sendingStatuses(): iterable
    {
        yield 'pending' => [ActionStatus::Pending];
        yield 'processing' => [ActionStatus::Processing];
    }

    /**
     * @return iterable<string, array{bool|null}>
     */
    public static function quoteAnswers(): iterable
    {
        yield 'no answer' => [null];
        yield 'potential quote, which a call cannot act on' => [true];
    }

    private function assertOnlyInTab(ContactSubmissionView $expected, string $id): void
    {
        self::assertSame([$expected->value], $this->tabsShowing($id));
    }

    /**
     * @return list<string>
     */
    private function tabsShowing(string $id): array
    {
        $tabs = [];
        foreach (ContactSubmissionView::cases() as $view) {
            if (\in_array($id, $this->idsInTab($view), true)) {
                $tabs[] = $view->value;
            }
        }

        return $tabs;
    }

    /**
     * @return list<string>
     */
    private function idsInTab(ContactSubmissionView $view): array
    {
        $repository = $this->app->make(ContactSubmissionDashboardQueryRepositoryInterface::class);
        $ids = [];
        $page = 1;
        do {
            $result = $repository->paginateView($view, PageRequest::from($page, 1000));
            foreach ($result->items as $item) {
                $ids[] = $item->id->value;
            }
        } while ($page++ < $result->lastPage);

        return $ids;
    }
}
