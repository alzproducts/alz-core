<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Marketing;

use App\Application\Contracts\Conversion\PotentialConversion\PotentialConversionAnnotationRepositoryInterface;
use App\Infrastructure\Marketing\Repositories\EloquentPotentialConversionAnnotationRepository;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use stdClass;
use Tests\TestCase;

#[CoversClass(EloquentPotentialConversionAnnotationRepository::class)]
final class EloquentPotentialConversionAnnotationRepositoryTest extends TestCase
{
    use DatabaseTransactions;

    private const string TABLE = 'marketing.potential_conversion_annotations';

    private PotentialConversionAnnotationRepositoryInterface $repository;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = $this->app->make(PotentialConversionAnnotationRepositoryInterface::class);
    }

    #[Test]
    public function dismissing_a_source_without_a_lead_inserts_a_dismissed_row(): void
    {
        $sourceId = Str::uuid()->toString();

        $this->repository->markDismissed($sourceId);

        self::assertNotNull($this->annotation($sourceId)?->dismissed_at);
    }

    #[Test]
    public function a_form_lead_blocks_dismissing_a_source_with_no_annotation_yet(): void
    {
        $submissionId = $this->insertSubmissionWithLead();

        $this->repository->markDismissed($submissionId);

        self::assertNull($this->annotation($submissionId));
    }

    #[Test]
    public function dismissing_an_existing_annotation_keeps_its_other_values(): void
    {
        $sourceId = Str::uuid()->toString();
        DB::table(self::TABLE)->insert(['source_id' => $sourceId, 'notes' => 'kept']);

        $this->repository->markDismissed($sourceId);

        $row = $this->annotation($sourceId);
        self::assertNotNull($row?->dismissed_at);
        self::assertSame('kept', $row->notes);
    }

    #[Test]
    public function an_attributed_call_lead_blocks_dismissing_an_existing_annotation(): void
    {
        $now = CarbonImmutable::now();
        $callId = $this->insertCallWithLeadOnVisit($now, $now->subHour());
        DB::table(self::TABLE)->insert(['source_id' => $callId]);

        $this->repository->markDismissed($callId);

        self::assertNull($this->annotation($callId)?->dismissed_at);
    }

    #[Test]
    public function a_call_lead_on_a_visit_outside_the_attribution_window_does_not_block_dismissal(): void
    {
        $now = CarbonImmutable::now();
        $windowHours = Config::integer('call-tracking.attribution_window_hours');
        $callId = $this->insertCallWithLeadOnVisit($now, $now->subHours($windowHours + 1));

        $this->repository->markDismissed($callId);

        self::assertNotNull($this->annotation($callId)?->dismissed_at);
    }

    #[Test]
    public function a_call_lead_inside_a_reused_visits_extended_window_blocks_dismissal(): void
    {
        $now = CarbonImmutable::now();
        $callId = $this->insertCallWithLeadOnVisit($now, $now->subHours(7), lastSeenAt: $now->subHour());

        $this->repository->markDismissed($callId);

        self::assertNull($this->annotation($callId));
    }

    #[Test]
    public function the_dashboard_view_attributes_a_call_inside_a_reused_visits_extended_window(): void
    {
        $now = CarbonImmutable::now();
        $callId = $this->insertCallWithLeadOnVisit($now, $now->subHours(7), lastSeenAt: $now->subHour(), gclid: 'CjwK-returning');

        $row = DB::table('marketing.potential_conversions_view')->where('id', $callId)->first();

        self::assertSame('CjwK-returning', $row?->gclid);
        self::assertSame('pending', $row->lead_status);
    }

    #[Test]
    public function dismissing_twice_keeps_the_first_dismissal_time(): void
    {
        $sourceId = Str::uuid()->toString();
        $firstDismissal = '2026-01-02 03:04:05+00';
        DB::table(self::TABLE)->insert(['source_id' => $sourceId, 'dismissed_at' => $firstDismissal]);

        $this->repository->markDismissed($sourceId);

        self::assertSame(
            CarbonImmutable::parse($firstDismissal)->getTimestamp(),
            CarbonImmutable::parse((string) $this->annotation($sourceId)?->dismissed_at)->getTimestamp(),
        );
    }

    #[Test]
    public function claiming_a_lead_records_the_quote_answer_and_keeps_the_other_values(): void
    {
        $newSourceId = Str::uuid()->toString();
        $annotatedSourceId = Str::uuid()->toString();
        DB::table(self::TABLE)->insert(['source_id' => $annotatedSourceId, 'is_potential_quote' => true, 'notes' => 'kept']);

        self::assertTrue($this->repository->claimForSending($newSourceId, true));
        self::assertTrue($this->repository->claimForSending($annotatedSourceId, false));

        self::assertTrue($this->annotation($newSourceId)?->is_potential_quote);
        self::assertFalse($this->annotation($annotatedSourceId)?->is_potential_quote);
        self::assertSame('kept', $this->annotation($annotatedSourceId)?->notes);
    }

    #[Test]
    public function a_dismissed_lead_cannot_be_claimed(): void
    {
        $sourceId = Str::uuid()->toString();
        $this->repository->markDismissed($sourceId);

        self::assertFalse($this->repository->claimForSending($sourceId, true));
        self::assertNull($this->annotation($sourceId)?->is_potential_quote);
    }

    #[Test]
    public function no_quote_can_be_recorded_for_a_lead_with_no_quote_answer(): void
    {
        $unannotatedId = $this->insertSubmissionWithLead();
        $unansweredId = $this->insertSubmissionWithLead();
        DB::table(self::TABLE)->insert(['source_id' => $unansweredId]);

        self::assertTrue($this->repository->markNoQuoteExpected($unannotatedId));
        self::assertTrue($this->repository->markNoQuoteExpected($unansweredId));

        self::assertFalse($this->annotation($unannotatedId)?->is_potential_quote);
        self::assertFalse($this->annotation($unansweredId)?->is_potential_quote);
    }

    #[Test]
    public function a_quote_action_blocks_recording_that_no_quote_is_expected(): void
    {
        $unannotatedId = $this->insertSubmissionWithLead(actionType: 'quote_issued');
        $annotatedId = $this->insertSubmissionWithLead(actionType: 'quote_issued');
        DB::table(self::TABLE)->insert(['source_id' => $annotatedId, 'is_potential_quote' => true]);

        self::assertFalse($this->repository->markNoQuoteExpected($unannotatedId));
        self::assertFalse($this->repository->markNoQuoteExpected($annotatedId));

        self::assertNull($this->annotation($unannotatedId));
        self::assertTrue($this->annotation($annotatedId)?->is_potential_quote);
    }

    #[Test]
    public function the_dashboard_view_attributes_calls_over_the_configured_window(): void
    {
        $definition = (string) DB::selectOne(
            "SELECT pg_get_viewdef('marketing.potential_conversions_view'::regclass) AS definition",
        )->definition;

        self::assertStringContainsString(
            \sprintf("COALESCE(visits.last_seen_at, visits.created_at) + '%02d:00:00'::interval", Config::integer('call-tracking.attribution_window_hours')),
            $definition,
        );
    }

    private function annotation(string $sourceId): ?stdClass
    {
        $row = DB::table(self::TABLE)->where('source_id', $sourceId)->first();
        self::assertTrue($row === null || $row instanceof stdClass);

        return $row;
    }

    private function insertSubmissionWithLead(string $actionType = 'lead_received'): string
    {
        $submissionId = Str::uuid()->toString();

        DB::table('public_ingest.contact_submissions')->insert([
            'id' => $submissionId,
            'name' => 'Annotation Test',
            'email' => 'annotation-test@example.com',
            'reason' => 'general',
            'message' => 'Seeded by EloquentPotentialConversionAnnotationRepositoryTest',
            'client_timestamp' => CarbonImmutable::now()->toIso8601String(),
            'ip_address' => '127.0.0.1',
        ]);
        DB::table('customer_service.contact_submission_actions')->insert([
            'id' => Str::uuid()->toString(),
            'contact_submission_id' => $submissionId,
            'action_type' => $actionType,
            'ad_platform' => 'google',
            'status' => 'pending',
            'attempts' => 0,
        ]);

        return $submissionId;
    }

    private function insertCallWithLeadOnVisit(
        CarbonImmutable $callAt,
        CarbonImmutable $visitAt,
        ?CarbonImmutable $lastSeenAt = null,
        ?string $gclid = null,
    ): string {
        $trackingNumber = '+4479' . \random_int(10_000_000, 99_999_999);
        $visitId = Str::uuid()->toString();
        $callId = Str::uuid()->toString();

        DB::table('customer_service.call_tracking_visits')->insert([
            'id' => $visitId,
            'marketing_consent_granted' => true,
            'tracking_number_shown' => $trackingNumber,
            'ip_address' => '127.0.0.1',
            'created_at' => $visitAt->toIso8601String(),
            'last_seen_at' => $lastSeenAt?->toIso8601String(),
            'gclid' => $gclid,
        ]);
        DB::table('customer_service.call_tracking_actions')->insert([
            'call_tracking_visit_id' => $visitId,
            'ad_platform' => 'google',
        ]);
        DB::table('customer_service.call_tracking_calls')->insert([
            'id' => $callId,
            'call_sid' => 'CA' . \mb_substr(\str_replace('-', '', $callId), 0, 32),
            'tracking_number_dialled' => $trackingNumber,
            'caller_phone_number' => '+447000000000',
            'call_status' => 'initiated',
            'created_at' => $callAt->toIso8601String(),
        ]);

        return $callId;
    }
}
