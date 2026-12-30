<?php

declare(strict_types=1);

namespace Tests\Advanced\CallTracking;

use App\Application\Contracts\Conversion\CallTracking\CallTrackingVisitRepositoryInterface;
use App\Domain\Conversion\CallTracking\ValueObjects\CallTrackingVisit;
use App\Domain\Conversion\CallTracking\ValueObjects\PhoneNumberE164;
use App\Domain\ValueObjects\Uuid;
use DateTimeImmutable;
use LogicException;
use Override;

/**
 * The visits table. As the real one does, it stamps a new visit with the time it is saved, and counts a visit as shown at its
 * last-seen time, or its created time when it was never seen again.
 *
 * The use case reads the real clock, so time passes here by moving every visit back.
 */
final class InMemoryVisits implements CallTrackingVisitRepositoryInterface
{
    /** @var array<string, CallTrackingVisit> visit id => visit */
    private array $visits = [];

    /** @var array<string, DateTimeImmutable> visit id => when its number was last shown */
    private array $lastShownAt = [];

    public function count(): int
    {
        return \count($this->visits);
    }

    public function passHours(int $hours): void
    {
        foreach ($this->lastShownAt as $id => $shownAt) {
            $this->lastShownAt[$id] = $shownAt->modify("-{$hours} hours");
        }
    }

    #[Override]
    public function save(CallTrackingVisit $visit): Uuid
    {
        $id = new Uuid(\sprintf('00000000-0000-4000-8000-%012d', \count($this->visits) + 1));
        $now = new DateTimeImmutable();
        $this->visits[$id->value] = new CallTrackingVisit(
            $visit->attribution,
            $visit->marketingConsentGranted,
            $visit->trackingNumberShown,
            $visit->ipAddress,
            $visit->userAgent,
            $id,
            $now,
        );
        $this->lastShownAt[$id->value] = $now;

        return $id;
    }

    #[Override]
    public function findById(Uuid $id): CallTrackingVisit
    {
        return $this->visits[$id->value] ?? throw new LogicException("No visit {$id->value} was saved");
    }

    #[Override]
    public function findRecentByClickIdForUpdate(string $clickId, DateTimeImmutable $after): ?CallTrackingVisit
    {
        $newest = null;
        foreach ($this->shownSince($after) as $id => $shownAt) {
            $attribution = $this->visits[$id]->attribution;
            $isSameClick = $attribution->gclid === $clickId || $attribution->msclkid === $clickId;
            if ($isSameClick && ($newest === null || $shownAt > $this->lastShownAt[$newest])) {
                $newest = $id;
            }
        }

        return $newest === null ? null : $this->visits[$newest];
    }

    #[Override]
    public function markSeen(Uuid $id, DateTimeImmutable $seenAt): void
    {
        $this->findById($id);
        $this->lastShownAt[$id->value] = $seenAt;
    }

    #[Override]
    public function findNumbersShownSince(DateTimeImmutable $after): array
    {
        $numbers = [];
        foreach (\array_keys($this->shownSince($after)) as $id) {
            $numbers[$this->visits[$id]->trackingNumberShown->value] = true;
        }

        return \array_map(PhoneNumberE164::from(...), \array_keys($numbers));
    }

    #[Override]
    public function findByCallId(Uuid $callId): CallTrackingVisit
    {
        throw new LogicException('Assigning a tracking number matches no call');
    }

    /**
     * @return array<string, DateTimeImmutable> visit id => when its number was last shown
     */
    private function shownSince(DateTimeImmutable $after): array
    {
        return \array_filter($this->lastShownAt, static fn(DateTimeImmutable $shownAt): bool => $shownAt > $after);
    }
}
