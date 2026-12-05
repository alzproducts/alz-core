<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Console\Commands;

use App\Application\Contracts\Shopwired\ShopwiredSyncDispatcherInterface;
use App\Domain\Catalog\Product\Commands\SetFreeDeliveryCommand;
use App\Domain\Catalog\Product\Enums\FreeDeliveryType;
use App\Presentation\Console\Commands\SetProductFreeDeliveryCommand;
use Mockery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(SetProductFreeDeliveryCommand::class)]
final class SetProductFreeDeliveryCommandTest extends TestCase
{
    #[Test]
    public function an_all_digit_identifier_is_a_product_id_and_anything_else_a_sku(): void
    {
        $dispatched = [];
        $dispatcher = Mockery::mock(ShopwiredSyncDispatcherInterface::class);
        $dispatcher->shouldReceive('dispatchFreeDeliveryUpdate')
            ->andReturnUsing(static function (SetFreeDeliveryCommand $command) use (&$dispatched): void {
                $dispatched[] = $command->identifier;
            });
        $this->app->instance(ShopwiredSyncDispatcherInterface::class, $dispatcher);

        $this->artisan('shopwired:set-free-delivery', ['identifiers' => ['5585518', 'SKU123', '12A'], '--type' => FreeDeliveryType::Express->value])
            ->assertSuccessful();

        self::assertSame([5585518, 'SKU123', '12A'], $dispatched);
    }
}
