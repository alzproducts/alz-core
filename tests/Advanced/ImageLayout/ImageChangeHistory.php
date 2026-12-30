<?php

declare(strict_types=1);

namespace Tests\Advanced\ImageLayout;

use App\Domain\Catalog\Product\ValueObjects\ProductImage;
use App\Domain\Catalog\Product\ValueObjects\ProductImageLayout;
use LogicException;

/**
 * One change played through: the product before it, the listing ShopWired gives afterwards, and that listing with the layout's
 * corrections applied. What should come out is worked out from the product before the change alone.
 *
 * @phpstan-import-type ChangeCase from ImageChangeCase
 * @phpstan-import-type Step from ImageChangeCase
 */
final readonly class ImageChangeHistory
{
    public const int NEW_PICTURE = 1000;

    private const int FIRST_STAFF_PICTURE = 2000;

    public ShopListing $before;

    public int $changedId;

    public ProductImageLayout $layout;

    public ShopListing $listed;

    /** @var list<ProductImage> */
    public array $corrections;

    public ShopListing $corrected;

    /** @var array<int, int> */
    public array $relinks;

    public ShopListing $relinked;

    /**
     * @param ChangeCase $case
     */
    public function __construct(
        private array $case,
    ) {
        $this->before = self::productBefore($case);
        $this->changedId = self::pick(\array_column($case['pictures'], 'id'), $case['changed']) ?? throw new LogicException('A product without pictures');

        $this->layout = $this->layoutAfterChange();
        $this->listed = $this->listingAfterChange();
        $this->corrections = $this->layout->imagesOutOfPlace($this->listed->pictures);
        $this->corrected = $this->listed->moved(\array_column($this->corrections, 'sortOrder', 'id'));
        $this->relinks = $this->layout->variationsToRelink($this->listed->pictures, $this->listed->variations());
        $this->relinked = $this->corrected->pointed($this->relinks);
    }

    public function isReplacement(): bool
    {
        return $this->case['change'] === ImageChange::Replacement->value;
    }

    /**
     * @return array<int, int> ID of each picture the layout has a place for => the position it should have, in order
     */
    public function rightPositions(): array
    {
        if ($this->case['change'] === ImageChange::RemovalWithoutPlaces->value) {
            return [];
        }

        $positions = [];
        foreach ($this->positionsBefore() as $id => $position) {
            $positions[$this->successorOf($id)] = $position;
        }

        return $positions;
    }

    /**
     * @return array<int, int> picture ID => position, by place in the list when pictures share one
     */
    public function positionsBefore(): array
    {
        return $this->before->hasSharedPosition() ? $this->before->renumbered()->positions() : $this->before->positions();
    }

    /**
     * @return array<int, int> variation ID => ID of the picture it should show, for each that showed one still listed
     */
    public function rightPictures(): array
    {
        $right = [];
        foreach (\array_keys($this->before->places) as $variationId) {
            $shown = $this->before->pictureShownBy($variationId);
            if ($shown !== null && isset($this->listed->positions()[$this->successorOf($shown)])) {
                $right[$variationId] = $this->successorOf($shown);
            }
        }

        return $right;
    }

    /**
     * Whether the picture's place in the corrected list is known. Nothing says which of two pictures ShopWired lists first when one
     * is moved to the position of the other, as happens with a picture the layout does not know.
     */
    public function hasKnownPlace(int $pictureId): bool
    {
        $positions = $this->corrected->positions();
        $sharing = \array_keys($positions, $positions[$pictureId] ?? null, true);

        return \count($sharing) === 1
            || \array_intersect_key($positions, \array_flip($sharing)) === \array_intersect_key($this->listed->positions(), \array_flip($sharing));
    }

    /**
     * @param ChangeCase $case
     */
    private static function productBefore(array $case): ShopListing
    {
        $pictures = [];
        $position = 0;
        foreach ($case['pictures'] as $picture) {
            $position += $picture['gap'];
            $pictures[] = new ProductImage($picture['id'], self::url($picture['id']), $picture['altText'], $position);
        }

        return new ShopListing($pictures, $case['variations'] === [] ? [] : \array_combine(\range(1, \count($case['variations'])), $case['variations']));
    }

    private function layoutAfterChange(): ProductImageLayout
    {
        $layout = ProductImageLayout::fromListing($this->before->pictures, $this->before->variations());

        return match (ImageChange::from($this->case['change'])) {
            ImageChange::Replacement => $layout->withReplacement($this->changedId, self::NEW_PICTURE, self::url(self::NEW_PICTURE), $this->case['newAltText']),
            ImageChange::Removal => $layout,
            ImageChange::RemovalWithoutPlaces => new ProductImageLayout([], $layout->variationImageIds),
        };
    }

    private function listingAfterChange(): ShopListing
    {
        $listing = $this->before;
        if ($this->isReplacement()) {
            $listing = $listing->with(new ProductImage(self::NEW_PICTURE, self::url(self::NEW_PICTURE), null, \max(0, ...$listing->positions()) + 1));
        }
        if (! $this->case['isOldStillListed']) {
            $listing = $listing->without($this->changedId);
        }

        foreach ($this->case['steps'] as $number => $step) {
            $listing = self::afterStep($listing, $step, self::FIRST_STAFF_PICTURE + $number);
        }

        return $listing;
    }

    /**
     * @param Step $step
     */
    private static function afterStep(ShopListing $listing, array $step, int $staffPictureId): ShopListing
    {
        $picture = self::pick(\array_column($listing->pictures, 'id'), $step['which']);
        $variation = self::pick(\array_keys($listing->places), $step['which']);

        return match (ShopStep::from($step['step'])) {
            ShopStep::MovePicture => $picture === null ? $listing : $listing->moved([$picture => $step['to']]),
            ShopStep::AddPicture => $listing->with(new ProductImage($staffPictureId, self::url($staffPictureId), 'By staff', $step['to'])),
            // intentional: the upload job never asks for corrections while the new picture is not listed.
            ShopStep::DeletePicture => $picture === null || $picture === self::NEW_PICTURE ? $listing : $listing->without($picture),
            ShopStep::RenumberPictures => $listing->renumbered(),
            ShopStep::PointVariation => $variation === null ? $listing : $listing->pointed([$variation => $step['to'] === 0 ? null : $step['to']]),
        };
    }

    /**
     * @param list<int> $ids
     */
    private static function pick(array $ids, int $which): ?int
    {
        return $ids === [] ? null : $ids[$which % \count($ids)] ?? null;
    }

    private function successorOf(int $pictureId): int
    {
        return $this->isReplacement() && $pictureId === $this->changedId ? self::NEW_PICTURE : $pictureId;
    }

    private static function url(int $pictureId): string
    {
        return "https://images.example.test/{$pictureId}.jpg";
    }
}
