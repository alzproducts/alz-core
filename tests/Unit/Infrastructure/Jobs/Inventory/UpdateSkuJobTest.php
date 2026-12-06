<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Jobs\Inventory;

use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Inventory\Commands\UpdateSkuCommand;
use App\Domain\Inventory\Enums\SkuUpdateReason;
use App\Infrastructure\Jobs\Inventory\UpdateSkuJob;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(UpdateSkuJob::class)]
final class UpdateSkuJobTest extends TestCase
{
    #[Test]
    public function every_sku_update_holds_the_one_linnworks_new_item_number_lock(): void
    {
        $generated = new UpdateSkuJob(UpdateSkuCommand::generated('OLD-1', SkuUpdateReason::Other));
        $provided = new UpdateSkuJob(UpdateSkuCommand::provided('OLD-2', Sku::fromString('NEW-2'), SkuUpdateReason::ShortenLongSku));

        self::assertSame(UpdateSkuJob::LINNWORKS_NEW_ITEM_NUMBER_LOCK, $generated->uniqueId());
        self::assertSame($generated->uniqueId(), $provided->uniqueId());
    }
}
