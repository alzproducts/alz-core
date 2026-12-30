<?php

declare(strict_types=1);

namespace Tests\Advanced\ImageUploads;

use App\Application\Catalog\DTOs\ProductImageShopCopyVersionDTO;
use App\Application\Catalog\DTOs\ProductImageUploadAttemptDTO;
use App\Application\Catalog\DTOs\ProductImageUploadDTO;
use App\Application\Catalog\DTOs\ProductImageUploadSubjectDTO;
use App\Application\Contracts\Catalog\ProductImageUploadRepositoryInterface;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;
use DateTimeImmutable;
use Override;

/**
 * The records of one product's images and the progress of their uploads, following the words of the repository contract.
 */
final class InMemoryImageUploads implements ProductImageUploadRepositoryInterface
{
    private const int SETTINGS_VERSION = 1;

    /** @var array<string, UploadProgress> by image ID, oldest row first */
    private array $progress = [];

    /** @var list<int> */
    private array $retiredIds = [];

    private int $attempts = 0;

    /**
     * @param array<string, ImageRecord> $records by image ID
     */
    public function __construct(
        private readonly RunFaults $faults,
        private readonly SimulatedClock $clock,
        private readonly array $records,
    ) {}

    /**
     * @return int|null seconds since the add call whose result was never saved, null without one
     */
    public function openAttemptAge(Uuid $imageId): ?int
    {
        $progress = $this->openProgress($imageId);

        return $progress === null ? null : $this->clock->now - $progress->attemptedAt;
    }

    /**
     * Whether any image has an add call whose result was never saved.
     */
    public function hasOpenAttempt(): bool
    {
        return \array_any($this->progress, static fn(UploadProgress $progress): bool => $progress->upload === null);
    }

    public function link(Uuid $imageId): string
    {
        return $this->faults->during(UploadCall::MakeLink, fn(): string => $this->record($imageId)->copy?->link()
            ?? throw new RecordNotFoundException('Shop copy', $imageId->value));
    }

    #[Override]
    public function subject(Uuid $imageId): ProductImageUploadSubjectDTO
    {
        $record = $this->record($imageId);
        $waiting = $record->waitingCopy();
        $progress = $this->openProgress($imageId);

        return new ProductImageUploadSubjectDTO(
            imageId: $imageId,
            productId: IntId::from(InMemoryShopwired::PRODUCT_ID),
            shopwiredImageId: $record->shopwiredImageId,
            waitingShopCopy: $waiting === null
                ? null
                : new ProductImageShopCopyVersionDTO($waiting->version, self::SETTINGS_VERSION, $waiting->width, $waiting->height),
            attempt: $progress === null ? null : $this->asOldAsHere($progress),
            altText: null,
        );
    }

    #[Override]
    public function unfinished(IntId $productId, ?Uuid $wantedId): array
    {
        $uploads = [];
        foreach ($this->progress as $progress) {
            $upload = $progress->upload;
            if ($upload !== null && ($this->record($upload->imageId)->failureReason === null || $upload->imageId->value === $wantedId?->value)) {
                $uploads[] = $upload;
            }
        }

        return $uploads;
    }

    #[Override]
    public function recordAttempt(Uuid $imageId, ProductImageUploadAttemptDTO $attempt): void
    {
        $this->faults->during(UploadCall::SaveAttempt, function () use ($imageId, $attempt): void {
            $this->progress[$imageId->value] = new UploadProgress($attempt, $this->clock->now, ++$this->attempts);
        });
    }

    #[Override]
    public function recordUploaded(ProductImageUploadDTO $upload): void
    {
        $this->faults->during(UploadCall::SaveNewId, function () use ($upload): void {
            if ($upload->replacedImageId !== null) {
                $this->retiredIds[] = $upload->replacedImageId;
            }

            $this->record($upload->imageId)->showAs($upload->image->id);
            $progress = $this->progress[$upload->imageId->value] ?? null;
            if ($progress !== null) {
                $this->progress[$upload->imageId->value] = $progress->withUpload($upload);
            }
        });
    }

    #[Override]
    public function recordLive(ProductImageUploadDTO $upload): void
    {
        $this->faults->during(UploadCall::SaveLive, function () use ($upload): void {
            $this->record($upload->imageId)->goLive($upload->shopCopy->masterVersion);
            unset($this->progress[$upload->imageId->value]);
        });
    }

    #[Override]
    public function recordFailure(Uuid $imageId, string $reason): void
    {
        $this->record($imageId)->fail($reason);
        if ($this->openProgress($imageId) !== null) {
            unset($this->progress[$imageId->value]);
        }
    }

    #[Override]
    public function forget(Uuid $imageId): void
    {
        unset($this->progress[$imageId->value]);
    }

    #[Override]
    public function openAttemptsAfter(ProductImageUploadSubjectDTO $subject, ProductImageUploadAttemptDTO $attempt): array
    {
        $order = $this->openProgress($subject->imageId)->order ?? 0;

        return \array_values(\array_map($this->asOldAsHere(...), \array_filter(
            $this->progress,
            static fn(UploadProgress $other): bool => $other->upload === null && $other->order > $order,
        )));
    }

    #[Override]
    public function retiredShopwiredImageIds(IntId $productId): array
    {
        return $this->retiredIds;
    }

    #[Override]
    public function deletedShopwiredImageIds(IntId $productId): array
    {
        return $this->retiredIds;
    }

    #[Override]
    public function shopwiredImageIdsOfOtherMasters(ProductImageUploadSubjectDTO $subject): array
    {
        $ids = [];
        foreach ($this->records as $record) {
            if ($record->copy !== null && $record->shopwiredImageId !== null && ! $record->imageId->equals($subject->imageId)) {
                $ids[] = $record->shopwiredImageId;
            }
        }

        return $ids;
    }

    private function record(Uuid $imageId): ImageRecord
    {
        return $this->records[$imageId->value] ?? throw new RecordNotFoundException('Product image', $imageId->value);
    }

    private function openProgress(Uuid $imageId): ?UploadProgress
    {
        $progress = $this->progress[$imageId->value] ?? null;

        return $progress?->upload === null ? $progress : null;
    }

    private function asOldAsHere(UploadProgress $progress): ProductImageUploadAttemptDTO
    {
        $age = $this->clock->now - $progress->attemptedAt;

        return new ProductImageUploadAttemptDTO(
            $progress->attempt->shopCopy,
            $progress->attempt->knownShopwiredImageIds,
            new DateTimeImmutable("-{$age} seconds"),
        );
    }
}
