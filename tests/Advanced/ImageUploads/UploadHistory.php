<?php

declare(strict_types=1);

namespace Tests\Advanced\ImageUploads;

use App\Domain\Exceptions\Api\AbstractApiException;
use App\Domain\Exceptions\Infrastructure\StorageOperationFailedException;
use App\Domain\ValueObjects\Uuid;
use Closure;

/**
 * Upload runs of one product's images, one at a time as the job's lock keeps them. The first image is in the shop already and
 * the second is new to it. Once the steps end, every image gets a run in which nothing goes wrong.
 *
 * @phpstan-import-type Step from UploadStepList
 */
final class UploadHistory
{
    public const int IMAGES = 2;

    private const array IMAGE_IDS = ['550e8400-e29b-41d4-a716-446655440001', '550e8400-e29b-41d4-a716-446655440002'];

    /** ShopWired serves a placeholder for the first seconds, so an attempt's image is looked for only after a minute. */
    private const int SETTLED_AFTER_SECONDS = 60;

    /** The issue of a known bug => the call and the fault left out of a run that starts with an add call whose result was never saved. */
    private const array FAULT_LEFT_OUT_WHILE_AN_ADD_IS_UNSURE = ['COR-607' => [UploadCall::ReadProduct, CallFault::Refused]];

    /** The issue of a known bug => the size staff pictures get instead while any image has such an add call. */
    private const array STAFF_SIZE_WHILE_AN_ADD_IS_UNSURE = ['COR-608' => InMemoryShopwired::OTHER_SIZE];

    private const int SECONDS_BEFORE_LAST_RUNS = 300;

    public readonly InMemoryImageUploads $uploads;

    public readonly InMemoryShopwired $shopwired;

    /** @var array<string, ImageRecord> by image ID */
    public readonly array $records;

    /** @var list<string> the saved IDs that a run left pointing at another image's picture */
    public private(set) array $wrongIds = [];

    /** @var list<string> why a run stopped in which nothing went wrong */
    public private(set) array $stoppedWithoutFault = [];

    /** @var list<ShopPicture> */
    private array $staffPictures = [];

    private readonly RunFaults $faults;

    private readonly SimulatedClock $clock;

    public function __construct()
    {
        $this->faults = new RunFaults();
        $this->clock = new SimulatedClock();
        $this->shopwired = new InMemoryShopwired($this->faults, $this->clock);
        $this->records = [
            self::IMAGE_IDS[0] => new ImageRecord(new Uuid(self::IMAGE_IDS[0]), $this->shopwired->addByStaff(InMemoryShopwired::OTHER_SIZE)->id),
            self::IMAGE_IDS[1] => new ImageRecord(new Uuid(self::IMAGE_IDS[1]), null),
        ];
        $this->uploads = new InMemoryImageUploads($this->faults, $this->clock, $this->records);
    }

    /**
     * @param Closure(Uuid): void $upload
     * @param list<Step> $steps
     */
    public function play(Closure $upload, array $steps): void
    {
        $records = \array_values($this->records);

        foreach ($steps as $step) {
            $record = $records[$step['image']] ?? $records[0];
            $this->clock->advance($step['secondsBefore']);
            if ($step['newCopySize'] !== null) {
                $record->giveNewCopy(ShopCopy::SIZES[$step['newCopySize']] ?? ShopCopy::SIZES[0]);
            }
            if ($step['staffAddSize'] !== null) {
                $this->addByStaff(ShopCopy::SIZES[$step['staffAddSize']] ?? ShopCopy::SIZES[0]);
            }

            $this->run($upload, $record, $step['faults']);
        }

        $this->clock->advance(self::SECONDS_BEFORE_LAST_RUNS);
        foreach ($records as $record) {
            $this->run($upload, $record, []);
        }
    }

    /**
     * @return list<string> the names of the pictures that customers should see after the last runs
     */
    public function wantedPictures(): array
    {
        $names = \array_map(static fn(ShopPicture $picture): string => $picture->name(), $this->staffPictures);
        foreach ($this->records as $record) {
            $first = $record->firstShopwiredImageId === null ? null : $this->shopwired->picture($record->firstShopwiredImageId);
            $wanted = $record->copy?->name() ?? $first?->name();
            if ($wanted !== null) {
                $names[] = $wanted;
            }
        }

        return $names;
    }

    /**
     * @param Closure(Uuid): void $upload
     * @param array<string, string> $faults
     */
    private function run(Closure $upload, ImageRecord $record, array $faults): void
    {
        $attemptAge = $this->uploads->openAttemptAge($record->imageId);
        $this->faults->startRun($attemptAge === null ? $faults : self::withoutKnownBugs($faults));

        try {
            $upload($record->imageId);
            if (! $this->faults->met && $record->waitingCopy() !== null) {
                $this->stoppedWithoutFault[] = "the run ended with {$record->waitingCopy()->name()} still waiting";
            }
        } catch (AbstractApiException|StorageOperationFailedException|WorkerDiedError $stop) {
            $mustWait = $attemptAge !== null && $attemptAge < self::SETTLED_AFTER_SECONDS;
            if (! $this->faults->met && ! $mustWait) {
                $this->stoppedWithoutFault[] = $stop::class . ": {$stop->getMessage()}";
            }
        }

        $this->noteWrongIds();
    }

    /**
     * @param array<string, string> $faults
     *
     * @return array<string, string>
     */
    private static function withoutKnownBugs(array $faults): array
    {
        foreach (self::FAULT_LEFT_OUT_WHILE_AN_ADD_IS_UNSURE as [$call, $fault]) {
            $faults = \array_filter(
                $faults,
                static fn(string $value, string $use): bool => $value !== $fault->value || ! RunFaults::isUseOf($use, $call),
                \ARRAY_FILTER_USE_BOTH,
            );
        }

        return $faults;
    }

    /**
     * @param array{int, int} $size width and height
     */
    private function addByStaff(array $size): void
    {
        $this->staffPictures[] = $this->shopwired->addByStaff(
            $this->uploads->hasOpenAttempt() ? self::STAFF_SIZE_WHILE_AN_ADD_IS_UNSURE['COR-608'] : $size,
        );
    }

    private function noteWrongIds(): void
    {
        foreach ($this->records as $record) {
            $picture = $record->shopwiredImageId === null ? null : $this->shopwired->picture($record->shopwiredImageId);

            if ($picture !== null && $picture->id !== $record->firstShopwiredImageId && $picture->copy?->isOf($record->imageId) !== true) {
                $this->wrongIds[] = "image {$record->imageId->value} has the ID of {$picture->name()}";
            }
        }
    }
}
