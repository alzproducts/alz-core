<?php

declare(strict_types=1);

namespace Tests\Advanced\ImageUploads;

use App\Application\Catalog\Services\EarlierProductImageUploadFinderService;
use App\Application\Catalog\Services\ProductImageRemovalFinisherService;
use App\Application\Catalog\Services\ProductImageUploadFinisherService;
use App\Application\Catalog\Services\ProductImageUploadSenderService;
use App\Application\Catalog\Services\ProductImageWorkFinisherService;
use App\Application\Catalog\UseCases\UploadToShopwiredUseCase;
use App\Application\Contracts\Catalog\ProductImageFileInspectorInterface;
use App\Application\Contracts\Catalog\ProductImageRemovalRepositoryInterface;
use App\Application\Contracts\Catalog\ProductImageShopCopyStorageInterface;
use App\Application\Contracts\Shopwired\ProductClientInterface;
use Closure;
use Illuminate\Contracts\Events\Dispatcher;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Tests\Advanced\Runner\AbstractPropertyTestCase;

/**
 * The rule: a shop copy is added to ShopWired exactly once and its new ID is saved, however often its upload is stopped and run
 * again. Left out: the known bugs UploadHistory lists, and an image of a shop copy's size that did not come from an upload, as
 * the design finds a lost add by its size alone.
 *
 * @phpstan-import-type Step from UploadStepList
 */
#[CoversNothing]
final class ImageUploadProperties extends AbstractPropertyTestCase
{
    #[Test]
    public function a_shop_copy_is_added_once_and_its_id_saved_however_often_the_upload_stops(): void
    {
        $this->checkHistories(static function (UploadHistory $history): void {
            $added = \array_map(static fn(ShopCopy $copy): string => $copy->name(), $history->shopwired->addedCopies());
            self::assertSame(\array_unique($added), $added, 'ShopWired was sent a copy twice');

            foreach ($history->records as $record) {
                if ($record->copy !== null) {
                    $saved = $record->shopwiredImageId === null ? null : $history->shopwired->picture($record->shopwiredImageId)?->copy;
                    self::assertSame($record->copy->name(), $saved?->name(), 'The saved ID is not that of the latest copy');
                }
            }
        });
    }

    #[Test]
    public function an_image_never_takes_the_id_of_another_images_picture(): void
    {
        $this->checkHistories(static function (UploadHistory $history): void {
            self::assertSame([], $history->wrongIds);
        });
    }

    #[Test]
    public function customers_see_only_the_latest_copy_of_each_image(): void
    {
        $this->checkHistories(static function (UploadHistory $history): void {
            $latest = [];
            foreach ($history->records as $record) {
                if ($record->copy !== null) {
                    $latest[] = $record->copy->name();
                }
            }
            $shown = \array_map(static fn(ShopCopy $copy): string => $copy->name(), $history->shopwired->shownCopies());

            self::assertEqualsCanonicalizing($latest, $shown);
        });
    }

    #[Test]
    public function a_run_in_which_nothing_goes_wrong_finishes_the_upload(): void
    {
        $this->checkHistories(static function (UploadHistory $history): void {
            self::assertSame([], $history->stoppedWithoutFault);
        });
    }

    /**
     * @param Closure(UploadHistory): void $rule
     */
    private function checkHistories(Closure $rule): void
    {
        $this->property(
            static function (array $steps) use ($rule): void {
                $history = new UploadHistory();
                /** @var list<Step> $steps */
                $history->play(self::useCase($history)->execute(...), $steps);

                $rule($history);
            },
            new UploadStepList(),
        );
    }

    private static function useCase(UploadHistory $history): UploadToShopwiredUseCase
    {
        // intentional: new stubs for each history, since a stub keeps every call it has had.
        $products = self::createStub(ProductClientInterface::class);
        $products->method('getProductById')->willReturnCallback($history->shopwired->product(...));
        $shopCopies = self::createStub(ProductImageShopCopyStorageInterface::class);
        $shopCopies->method('temporaryUrl')->willReturnCallback($history->uploads->link(...));
        $inspector = self::createStub(ProductImageFileInspectorInterface::class);
        $inspector->method('inspect')->willReturnCallback(InMemoryShopwired::inspect(...));
        $removals = self::createStub(ProductImageRemovalRepositoryInterface::class);
        $removals->method('started')->willReturn([]);
        $logger = new NullLogger();

        return new UploadToShopwiredUseCase(
            $history->uploads,
            new ProductImageUploadSenderService(
                $history->uploads,
                $products,
                $history->shopwired,
                $shopCopies,
                new EarlierProductImageUploadFinderService($history->uploads, $history->shopwired, $inspector),
            ),
            new ProductImageWorkFinisherService(
                $history->uploads,
                new ProductImageUploadFinisherService($history->uploads, $products, $history->shopwired, self::createStub(Dispatcher::class)),
                $removals,
                new ProductImageRemovalFinisherService($removals, $history->uploads, $products, $history->shopwired),
                $logger,
            ),
            $logger,
        );
    }
}
