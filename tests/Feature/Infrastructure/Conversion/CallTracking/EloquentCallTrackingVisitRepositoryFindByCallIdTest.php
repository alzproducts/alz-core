<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Conversion\CallTracking;

use App\Application\Contracts\Conversion\CallTracking\CallTrackingVisitRepositoryInterface;
use App\Domain\Conversion\CallTracking\Exceptions\AmbiguousCallAttributionException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Conversion\CallTracking\Repositories\EloquentCallTrackingVisitRepository;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(EloquentCallTrackingVisitRepository::class)]
final class EloquentCallTrackingVisitRepositoryFindByCallIdTest extends TestCase
{
    use DatabaseTransactions;

    private CallTrackingVisitRepositoryInterface $repository;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = $this->app->make(CallTrackingVisitRepositoryInterface::class);
    }

    #[Test]
    public function it_returns_the_single_visit_attributed_to_the_call(): void
    {
        $trackingNumber = self::trackingNumber();
        $now = CarbonImmutable::now();
        $visitId = $this->insertVisit($trackingNumber, $now->subHour());
        $callId = $this->insertCall($trackingNumber, $now);

        $visit = $this->repository->findByCallId(new Uuid($callId));

        self::assertSame($visitId, $visit->id?->value);
    }

    #[Test]
    public function it_rejects_a_call_matching_more_than_one_visit(): void
    {
        $trackingNumber = self::trackingNumber();
        $now = CarbonImmutable::now();
        $this->insertVisit($trackingNumber, $now->subHours(3));
        $this->insertVisit($trackingNumber, $now->subHours(2));
        $this->insertVisit($trackingNumber, $now->subHour());
        $callId = $this->insertCall($trackingNumber, $now);

        $this->expectException(AmbiguousCallAttributionException::class);

        $this->repository->findByCallId(new Uuid($callId));
    }

    #[Test]
    public function it_reports_a_call_with_no_visit_as_not_found(): void
    {
        $callId = $this->insertCall(self::trackingNumber(), CarbonImmutable::now());

        $this->expectException(RecordNotFoundException::class);

        $this->repository->findByCallId(new Uuid($callId));
    }

    #[Test]
    public function a_call_after_a_reuse_resolves_to_the_reused_visit_past_its_first_window(): void
    {
        $trackingNumber = self::trackingNumber();
        $visitId = $this->insertVisit($trackingNumber, self::at('10:00'), lastSeenAt: self::at('15:30'));
        $callId = $this->insertCall($trackingNumber, self::at('16:20'));

        $visit = $this->repository->findByCallId(new Uuid($callId));

        self::assertSame($visitId, $visit->id?->value);
    }

    #[Test]
    public function a_call_is_ambiguous_when_a_reused_visit_and_a_newer_visit_are_both_live(): void
    {
        $trackingNumber = self::trackingNumber();
        $this->insertVisit($trackingNumber, self::at('10:00'), lastSeenAt: self::at('15:30'));
        $this->insertVisit($trackingNumber, self::at('16:10'));
        $callId = $this->insertCall($trackingNumber, self::at('16:20'));

        $this->expectException(AmbiguousCallAttributionException::class);

        $this->repository->findByCallId(new Uuid($callId));
    }

    #[Test]
    public function a_call_made_before_the_reuse_still_resolves_to_the_visit(): void
    {
        $trackingNumber = self::trackingNumber();
        $visitId = $this->insertVisit($trackingNumber, self::at('10:00'), lastSeenAt: self::at('15:30'));
        $callId = $this->insertCall($trackingNumber, self::at('12:00'));

        $visit = $this->repository->findByCallId(new Uuid($callId));

        self::assertSame($visitId, $visit->id?->value);
    }

    #[Test]
    public function a_call_past_the_window_of_the_last_reuse_is_not_found(): void
    {
        $trackingNumber = self::trackingNumber();
        $this->insertVisit($trackingNumber, self::at('10:00'), lastSeenAt: self::at('15:30'));
        $callId = $this->insertCall($trackingNumber, self::at('21:31'));

        $this->expectException(RecordNotFoundException::class);

        $this->repository->findByCallId(new Uuid($callId));
    }

    private static function at(string $time): CarbonImmutable
    {
        return CarbonImmutable::parse("2026-03-02 {$time}", 'UTC');
    }

    private static function trackingNumber(): string
    {
        return '+4479' . \random_int(10_000_000, 99_999_999);
    }

    private function insertVisit(string $trackingNumber, CarbonImmutable $createdAt, ?CarbonImmutable $lastSeenAt = null): string
    {
        $id = Str::uuid()->toString();

        DB::table('customer_service.call_tracking_visits')->insert([
            'id' => $id,
            'marketing_consent_granted' => true,
            'tracking_number_shown' => $trackingNumber,
            'ip_address' => '127.0.0.1',
            'created_at' => $createdAt->toIso8601String(),
            'last_seen_at' => $lastSeenAt?->toIso8601String(),
        ]);

        return $id;
    }

    private function insertCall(string $trackingNumber, CarbonImmutable $createdAt): string
    {
        $id = Str::uuid()->toString();

        DB::table('customer_service.call_tracking_calls')->insert([
            'id' => $id,
            'call_sid' => 'CA' . \mb_substr(\str_replace('-', '', $id), 0, 32),
            'tracking_number_dialled' => $trackingNumber,
            'caller_phone_number' => '+447000000000',
            'call_status' => 'initiated',
            'created_at' => $createdAt->toIso8601String(),
        ]);

        return $id;
    }
}
