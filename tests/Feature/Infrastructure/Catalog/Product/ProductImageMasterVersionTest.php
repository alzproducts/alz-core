<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Catalog\Product;

use App\Application\Contracts\Catalog\ProductImageRepositoryInterface;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Catalog\Product\Repositories\EloquentProductImageRepository;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\AddsProductImageMasters;
use Tests\TestCase;

#[CoversClass(EloquentProductImageRepository::class)]
final class ProductImageMasterVersionTest extends TestCase
{
    use AddsProductImageMasters;
    use DatabaseTransactions;

    #[Test]
    public function a_second_master_is_stored_as_version_2_beside_version_1(): void
    {
        $imageId = $this->productImage(9301);
        $this->addMaster($this->productImage(9302), version: 1, width: 640, height: 480);

        $this->addMaster($imageId, $this->nextVersion($imageId), width: 800, height: 600);
        $this->addMaster($imageId, $this->nextVersion($imageId), width: 3000, height: 2000);

        self::assertSame([
            [1, "masters/{$imageId->value}/1.jpg", 800, 600],
            [2, "masters/{$imageId->value}/2.jpg", 3000, 2000],
        ], $this->masters($imageId));
    }

    #[Test]
    public function a_version_already_taken_is_refused(): void
    {
        $imageId = $this->productImage(9301);
        $this->addMaster($imageId, version: 1, width: 800, height: 600);

        $this->expectException(DuplicateRecordException::class);

        $this->addMaster($imageId, version: 1, width: 3000, height: 2000, storageKey: 'masters/another-key.jpg');
    }

    private function nextVersion(Uuid $imageId): int
    {
        return $this->app->make(ProductImageRepositoryInterface::class)->nextMasterVersion($imageId);
    }

    /** @return list<array{int, string, int, int}> */
    private function masters(Uuid $imageId): array
    {
        return \array_map(
            static fn(object $row): array => [$row->version, $row->storage_key, $row->width, $row->height],
            DB::table('catalog.product_image_masters')->where('product_image_id', $imageId->value)->orderBy('version')->get()->all(),
        );
    }
}
