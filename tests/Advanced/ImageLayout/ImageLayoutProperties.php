<?php

declare(strict_types=1);

namespace Tests\Advanced\ImageLayout;

use App\Domain\Catalog\Product\ValueObjects\ProductImage;
use App\Domain\Catalog\Product\ValueObjects\ProductImageLayout;
use Closure;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\Advanced\Runner\AbstractPropertyTestCase;

/**
 * The rule: after a picture is replaced or removed, the other pictures keep their places and each variation still shows the
 * picture it showed. Left out, as nothing says what should happen: which picture comes first when one is moved to the position
 * of a picture the layout does not know, a listing that is not in order of position, and two pictures with one ID.
 *
 * @phpstan-import-type ChangeCase from ImageChangeCase
 */
#[CoversNothing]
final class ImageLayoutProperties extends AbstractPropertyTestCase
{
    #[Test]
    public function every_kept_picture_is_back_in_its_place_after_the_corrections(): void
    {
        $this->checkChanges(static function (ImageChangeHistory $history): void {
            self::assertSame(
                \array_intersect_key($history->rightPositions(), $history->listed->positions()),
                \array_intersect_key($history->corrected->positions(), $history->rightPositions()),
            );
        });
    }

    #[Test]
    public function the_new_picture_takes_the_replaced_ones_place(): void
    {
        $this->checkReplacements(static function (ImageChangeHistory $history): void {
            self::assertSame(
                $history->positionsBefore()[$history->changedId] ?? null,
                $history->corrected->picture(ImageChangeHistory::NEW_PICTURE)?->sortOrder,
            );
        });
    }

    #[Test]
    public function only_pictures_out_of_place_are_moved(): void
    {
        $this->checkChanges(static function (ImageChangeHistory $history): void {
            $kept = \array_column($history->layout->images, 'description', 'id');

            foreach ($history->corrections as $correction) {
                $listed = $history->listed->picture($correction->id);

                self::assertArrayHasKey($correction->id, $history->rightPositions(), "Picture {$correction->id} has no place to go back to");
                self::assertNotSame($listed?->sortOrder, $correction->sortOrder, "Picture {$correction->id} was in its place");
                self::assertSame($listed?->url, $correction->url);
                self::assertContains($correction->description, [$listed->description, $kept[$correction->id] ?? null]);
            }
        });
    }

    #[Test]
    public function the_corrections_come_lowest_position_first(): void
    {
        $this->checkChanges(static function (ImageChangeHistory $history): void {
            $positions = \array_column($history->corrections, 'sortOrder');
            $ascending = $positions;
            \sort($ascending);

            self::assertSame($ascending, $positions);
        });
    }

    #[Test]
    public function every_variation_shows_the_picture_it_showed_before(): void
    {
        $this->checkChanges(static function (ImageChangeHistory $history): void {
            foreach ($history->rightPictures() as $variationId => $pictureId) {
                if ($history->hasKnownPlace($pictureId)) {
                    self::assertSame($pictureId, $history->relinked->pictureShownBy($variationId), "Variation {$variationId} shows another picture");
                }
            }
        });
    }

    #[Test]
    public function only_variations_showing_another_picture_are_relinked(): void
    {
        $this->checkChanges(static function (ImageChangeHistory $history): void {
            $rightPictures = $history->rightPictures();

            foreach (\array_keys($history->relinks) as $variationId) {
                self::assertArrayHasKey($variationId, $rightPictures, "Variation {$variationId} has no picture to go back to");

                if ($history->hasKnownPlace($rightPictures[$variationId])) {
                    self::assertNotSame($rightPictures[$variationId], $history->corrected->pictureShownBy($variationId), "Variation {$variationId} showed its picture");
                }
            }
        });
    }

    #[Test]
    public function a_replacement_keeps_the_old_alt_text_unless_a_new_one_is_given(): void
    {
        $this->property(
            static function (array $case): void {
                /** @var ChangeCase $case */
                $altText = $case['newAltText'] ?? 'New alt text';
                $kept = new ImageChangeHistory([...$case, 'change' => ImageChange::Replacement->value, 'newAltText' => null]);
                $given = new ImageChangeHistory([...$case, 'change' => ImageChange::Replacement->value, 'newAltText' => $altText]);

                self::assertSame([$kept->before->picture($kept->changedId)?->description], \array_column(self::newPictures($kept->layout), 'description'));
                self::assertSame([$altText], \array_column(self::newPictures($given->layout), 'description'));
            },
            new ImageChangeCase(),
        );
    }

    #[Test]
    public function the_new_picture_is_held_under_its_own_url(): void
    {
        $this->checkReplacements(static function (ImageChangeHistory $history): void {
            self::assertSame(
                [$history->listed->picture(ImageChangeHistory::NEW_PICTURE)?->url],
                \array_column(self::newPictures($history->layout), 'url'),
            );
        });
    }

    #[Test]
    public function a_replacement_leaves_every_other_picture_as_it_was(): void
    {
        $this->checkReplacements(static function (ImageChangeHistory $history): void {
            $others = static fn(ProductImage $picture): bool => ! \in_array($picture->id, [$history->changedId, ImageChangeHistory::NEW_PICTURE], true);

            self::assertSame(
                self::fields(\array_filter($history->before->moved($history->positionsBefore())->pictures, $others)),
                self::fields(\array_filter($history->layout->images, $others)),
            );
        });
    }

    #[Test]
    public function pictures_sharing_a_position_are_numbered_by_their_place_in_the_list(): void
    {
        $this->checkChanges(static function (ImageChangeHistory $history): void {
            $layout = ProductImageLayout::fromListing($history->before->pictures, []);

            self::assertSame(self::fields($history->before->moved($history->positionsBefore())->pictures), self::fields($layout->images));
        });
    }

    /**
     * @param array<int, ProductImage> $pictures
     *
     * @return array<int, array<string, int|string|null>> each picture's fields, by its place in the list
     */
    private static function fields(array $pictures): array
    {
        return \array_map(static fn(ProductImage $picture): array => $picture->toArray(), $pictures);
    }

    /**
     * @return list<ProductImage> one for each time the layout holds the new picture
     */
    private static function newPictures(ProductImageLayout $layout): array
    {
        return \array_values(\array_filter($layout->images, static fn(ProductImage $picture): bool => $picture->id === ImageChangeHistory::NEW_PICTURE));
    }

    /**
     * @param Closure(ImageChangeHistory): void $rule
     */
    private function checkReplacements(Closure $rule): void
    {
        $this->property(
            static function (array $case) use ($rule): void {
                /** @var ChangeCase $case */
                $rule(new ImageChangeHistory([...$case, 'change' => ImageChange::Replacement->value]));
            },
            new ImageChangeCase(),
        );
    }

    /**
     * @param Closure(ImageChangeHistory): void $rule
     */
    private function checkChanges(Closure $rule): void
    {
        $this->property(
            static function (array $case) use ($rule): void {
                /** @var ChangeCase $case */
                $rule(new ImageChangeHistory($case));
            },
            new ImageChangeCase(),
        );
    }
}
