<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Database;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\SeedsShopwiredProductSkus;
use Tests\TestCase;

#[CoversNothing]
final class ProductImageBackfillMigrationTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsShopwiredProductSkus;

    private const string MIGRATION = 'database/migrations/2026_12_23_100002_seed_catalog_product_images_from_synced_products.php';

    private const int TWO_IMAGES = 2147460001;

    private const int ONE_IMAGE = 2147460002;

    private const int EMPTY_LIST = 2147460003;

    private int $nextShopwiredExternalId = self::TWO_IMAGES;

    #[Test]
    public function it_adds_one_record_per_synced_image_and_none_on_a_second_run(): void
    {
        $this->seedProduct(self::TWO_IMAGES, [
            ['id' => 9001, 'url' => 'https://cdn.example.test/a.jpg', 'description' => 'Front', 'sort_order' => 0],
            ['id' => 9002, 'url' => 'https://cdn.example.test/b.jpg', 'description' => null, 'sort_order' => 1],
        ]);
        $this->seedProduct(self::ONE_IMAGE, [
            ['id' => 9003, 'url' => 'https://cdn.example.test/c.png', 'description' => null, 'sort_order' => 4],
        ]);
        $this->seedProduct(self::EMPTY_LIST, []);

        $this->migration()->up();
        $this->migration()->up();

        self::assertSame([
            [self::TWO_IMAGES, 9001, 'https://cdn.example.test/a.jpg', 0],
            [self::TWO_IMAGES, 9002, 'https://cdn.example.test/b.jpg', 1],
            [self::ONE_IMAGE, 9003, 'https://cdn.example.test/c.png', 4],
        ], $this->records());
    }

    /** @param list<array{id: int, url: string, description: string|null, sort_order: int}> $images */
    private function seedProduct(int $externalId, array $images): void
    {
        $this->product('IMG-BACKFILL-' . $externalId, 'Image backfill product');
        DB::table('shopwired.products')
            ->where('external_id', $externalId)
            ->update(['images' => \json_encode($images)]);
    }

    /** @return list<array{int, int, string, int}> */
    private function records(): array
    {
        return \array_map(
            static fn(object $row): array => [$row->product_external_id, $row->shopwired_image_id, $row->shopwired_url, $row->position],
            DB::table('catalog.product_images')
                ->whereBetween('product_external_id', [self::TWO_IMAGES, self::EMPTY_LIST])
                ->orderBy('shopwired_image_id')
                ->get()
                ->all(),
        );
    }

    private function migration(): Migration
    {
        return require \base_path(self::MIGRATION);
    }
}
