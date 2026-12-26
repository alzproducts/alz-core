<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Shopwired;

use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Inventory\ValueObjects\ItemStockLevel;
use App\Infrastructure\Shopwired\Repositories\EloquentProductStockRepository;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\SeedsShopwiredProductSkus;
use Tests\TestCase;

#[CoversClass(EloquentProductStockRepository::class)]
final class EloquentProductStockRepositoryTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsShopwiredProductSkus;

    private int $nextShopwiredExternalId = 2_147_480_301;

    #[Test]
    public function a_confirmed_push_stores_the_stock_and_clears_the_unconfirmed_mark(): void
    {
        $this->product('STOCK-PUSH-CONFIRMED', 'Confirmed push');
        $this->product('STOCK-PUSH-LOST', 'Push with a lost reply');
        $confirmed = new ItemStockLevel(Sku::fromTrusted('STOCK-PUSH-CONFIRMED'), 12);
        $lost = new ItemStockLevel(Sku::fromTrusted('STOCK-PUSH-LOST'), 12);
        $repository = $this->app->make(EloquentProductStockRepository::class);

        $repository->markPushUnconfirmed([$confirmed, $lost]);
        $repository->recordConfirmedPush([$confirmed]);

        self::assertSame(
            ['STOCK-PUSH-CONFIRMED' => 12, 'STOCK-PUSH-LOST' => 5],
            DB::table('shopwired.products')->where('sku', 'like', 'STOCK-PUSH-%')->orderBy('sku')->pluck('stock', 'sku')->all(),
        );
        self::assertSame(['STOCK-PUSH-LOST'], self::unconfirmedSkus($repository));
    }

    #[Test]
    public function a_sku_pushed_again_before_it_is_confirmed_stays_unconfirmed_once(): void
    {
        $level = new ItemStockLevel(Sku::fromTrusted('STOCK-PUSH-TWICE'), 3);
        $repository = $this->app->make(EloquentProductStockRepository::class);

        $repository->markPushUnconfirmed([$level]);
        $repository->markPushUnconfirmed([$level]);

        self::assertSame(['STOCK-PUSH-TWICE'], self::unconfirmedSkus($repository));
    }

    #[Test]
    public function marking_an_already_marked_sku_raises_its_attempts(): void
    {
        $level = new ItemStockLevel(Sku::fromTrusted('STOCK-PUSH-ATTEMPTS'), 3);
        $repository = $this->app->make(EloquentProductStockRepository::class);

        $repository->markPushUnconfirmed([$level]);
        self::assertSame([1], self::attempts('STOCK-PUSH-ATTEMPTS'));

        $repository->markPushUnconfirmed([$level]);
        self::assertSame([2], self::attempts('STOCK-PUSH-ATTEMPTS'));
    }

    #[Test]
    public function a_confirmed_push_clears_the_attempt_count(): void
    {
        $this->product('STOCK-PUSH-CLEARED', 'Confirmed after two attempts');
        $level = new ItemStockLevel(Sku::fromTrusted('STOCK-PUSH-CLEARED'), 3);
        $repository = $this->app->make(EloquentProductStockRepository::class);
        $repository->markPushUnconfirmed([$level]);
        $repository->markPushUnconfirmed([$level]);

        $repository->recordConfirmedPush([$level]);
        self::assertSame([], self::attempts('STOCK-PUSH-CLEARED'));

        $repository->markPushUnconfirmed([$level]);
        self::assertSame([1], self::attempts('STOCK-PUSH-CLEARED'));
    }

    /**
     * @return list<mixed>
     */
    private static function attempts(string $sku): array
    {
        return DB::table('shopwired.unconfirmed_stock_pushes')->where('sku', $sku)->pluck('attempts')->values()->all();
    }

    /**
     * @return list<string> this test's own SKUs, since a sync against the shared local database may have left others
     */
    private static function unconfirmedSkus(EloquentProductStockRepository $repository): array
    {
        $skus = \array_map(static fn(Sku $sku): string => $sku->value, $repository->getUnconfirmedPushSkus());

        return \array_values(\array_filter($skus, static fn(string $sku): bool => \str_starts_with($sku, 'STOCK-PUSH-')));
    }
}
