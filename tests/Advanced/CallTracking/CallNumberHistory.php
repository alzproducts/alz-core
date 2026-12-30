<?php

declare(strict_types=1);

namespace Tests\Advanced\CallTracking;

use App\Application\Conversion\CallTracking\Commands\AssignTrackingNumberCommand;
use App\Application\Conversion\CallTracking\Results\AssignTrackingNumberResult;
use App\Application\Conversion\CallTracking\UseCases\AssignTrackingNumberUseCase;
use App\Domain\ContactSubmission\ValueObjects\MarketingAttribution;
use App\Domain\Conversion\CallTracking\ValueObjects\PhoneNumberE164;
use App\Domain\ValueObjects\IpAddress;
use Psr\Log\NullLogger;

/**
 * A few visitors asking for a number over some hours, played through the real use case, beside a model of who was shown which
 * number and when. Every expected value comes from the model.
 *
 * A visitor is one person: with a click ID the site knows them again, without one each request looks new.
 *
 * @phpstan-import-type Request from RequestList
 * @phpstan-type Holding array{since: int, shown: int}
 * @phpstan-type Visit array{number: string, id: string, shown: int}
 */
final class CallNumberHistory
{
    public const int LONGEST_WINDOW = 4;

    private const string BUSINESS_NUMBER = '+441632960999';

    /** @var list<string> a new visit got a number another visitor's visit still held, while a number was free */
    public private(set) array $liveNumbersGivenToAnother = [];

    /** @var list<string> as above, where the other visitor's visit was older than the window and live only by its last request */
    public private(set) array $numbersTakenAfterAReturn = [];

    /** @var list<string> a returning click ID got another number or visit than the one it was last shown */
    public private(set) array $returnsToAnotherVisit = [];

    /** @var list<string> a returning click ID left one more visit stored */
    public private(set) array $returnsThatAddedAVisit = [];

    private readonly InMemoryVisits $visits;

    private readonly AssignTrackingNumberUseCase $useCase;

    /** @var list<string> */
    private readonly array $pool;

    private int $hour = 0;

    /** @var array<string, array<int, Holding>> number => visitor => the hours their newest visit on it was created and last shown */
    private array $holdings = [];

    /** @var array<int, Visit> visitor with a click ID => the visit they were shown last */
    private array $newestVisits = [];

    /**
     * @param int $counter where the rotation through the pool starts
     */
    public function __construct(int $poolSize, private readonly int $visitors, private readonly int $windowHours, int $counter)
    {
        $this->pool = \array_map(
            static fn(int $place): string => \sprintf('+4416329600%02d', $place),
            \range(1, $poolSize),
        );
        $this->visits = new InMemoryVisits();
        $this->useCase = new AssignTrackingNumberUseCase(
            $this->visits,
            new InMemoryNumbers($this->pool, $counter),
            new DirectDatabase(),
            new NullLogger(),
            PhoneNumberE164::from(self::BUSINESS_NUMBER),
            $windowHours,
        );
    }

    /**
     * @param list<Request> $requests
     */
    public function play(array $requests): void
    {
        foreach ($requests as $request) {
            $this->hour += $request['wait'];
            $this->visits->passHours($request['wait']);

            if ($request['consent']) {
                $this->ask($request['visitor'] % $this->visitors);
            } else {
                $this->useCase->execute(self::command($request['visitor'] % $this->visitors, false));
            }
        }
    }

    private function ask(int $visitor): void
    {
        $returningTo = $this->liveVisitOf($visitor);
        $hadFreeNumber = $this->freeNumbers() !== [];
        $visitsBefore = $this->visits->count();

        $result = $this->useCase->execute(self::command($visitor, true));

        if ($returningTo !== null) {
            $this->checkReturn($visitor, $returningTo, $result, $visitsBefore);
        } elseif ($result->callVisitId !== null) {
            $this->checkNewVisit($visitor, $result->phoneNumber->value, $hadFreeNumber);
            $this->remember($visitor, $result->phoneNumber->value, $result->callVisitId->value);
        }
    }

    /**
     * @param Visit $returningTo
     */
    private function checkReturn(int $visitor, array $returningTo, AssignTrackingNumberResult $result, int $visitsBefore): void
    {
        $given = ['number' => $result->phoneNumber->value, 'id' => $result->callVisitId?->value];
        if ($given !== ['number' => $returningTo['number'], 'id' => $returningTo['id']]) {
            $this->returnsToAnotherVisit[] = "{$this->at($visitor)} came back to {$returningTo['number']} on visit {$returningTo['id']}"
                . " and got {$given['number']} on visit " . ($given['id'] ?? 'none');
        }
        if ($this->visits->count() !== $visitsBefore) {
            $this->returnsThatAddedAVisit[] = "{$this->at($visitor)} came back to visit {$returningTo['id']} and another visit was stored";
        }

        $this->holdings[$returningTo['number']][$visitor]['shown'] = $this->hour;
        $this->newestVisits[$visitor]['shown'] = $this->hour;
    }

    private function checkNewVisit(int $visitor, string $number, bool $hadFreeNumber): void
    {
        if (! $hadFreeNumber) {
            return;
        }

        foreach ($this->holdings[$number] ?? [] as $holder => $holding) {
            if ($holder === $visitor || ! $this->isInsideWindow($holding['shown'])) {
                continue;
            }

            $shownAgo = $this->hour - $holding['shown'];
            $failure = "{$this->at($visitor)} was given {$number}, shown to visitor {$holder} {$shownAgo} hours before, with another number free";
            $this->liveNumbersGivenToAnother[] = $failure;
            if (! $this->isInsideWindow($holding['since'])) {
                $this->numbersTakenAfterAReturn[] = $failure;
            }
        }
    }

    private function remember(int $visitor, string $number, string $visitId): void
    {
        $this->holdings[$number][$visitor] = ['since' => $this->hour, 'shown' => $this->hour];
        if (self::hasClickId($visitor)) {
            $this->newestVisits[$visitor] = ['number' => $number, 'id' => $visitId, 'shown' => $this->hour];
        }
    }

    /**
     * @return Visit|null
     */
    private function liveVisitOf(int $visitor): ?array
    {
        $visit = $this->newestVisits[$visitor] ?? null;

        return $visit !== null && $this->isInsideWindow($visit['shown']) ? $visit : null;
    }

    /**
     * @return list<string> the pool numbers no visit holds inside the window
     */
    private function freeNumbers(): array
    {
        return \array_values(\array_filter($this->pool, fn(string $number): bool => ! \array_any(
            $this->holdings[$number] ?? [],
            fn(array $holding): bool => $this->isInsideWindow($holding['shown']),
        )));
    }

    private function isInsideWindow(int $hour): bool
    {
        return $this->hour - $hour < $this->windowHours;
    }

    private function at(int $visitor): string
    {
        return "Hour {$this->hour}: visitor {$visitor}";
    }

    private static function hasClickId(int $visitor): bool
    {
        return $visitor % 4 !== 1;
    }

    private static function command(int $visitor, bool $consent): AssignTrackingNumberCommand
    {
        $attribution = match ($visitor % 4) {
            0 => new MarketingAttribution(gclid: "google-click-{$visitor}"),
            1 => new MarketingAttribution(utmSource: 'newsletter'),
            2 => new MarketingAttribution(msclkid: "bing-click-{$visitor}"),
            default => new MarketingAttribution(gclid: "google-click-{$visitor}", msclkid: "bing-click-{$visitor}"),
        };

        return new AssignTrackingNumberCommand($attribution, $consent, IpAddress::from('192.0.2.' . ($visitor + 1)), 'Mozilla/5.0');
    }
}
