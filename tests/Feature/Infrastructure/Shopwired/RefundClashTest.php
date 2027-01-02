<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Shopwired;

use App\Application\Contracts\Shopwired\OrderRepositoryInterface;
use App\Infrastructure\Shopwired\Responses\OrderResponse;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Process\Process;
use Tests\TestCase;
use Tests\Unit\Infrastructure\Shopwired\Fixtures\ShopwiredOrderPayload;
use Throwable;

final class RefundClashTest extends TestCase
{
    private const int ORDER_ID = 2_147_296_902;

    protected function tearDown(): void
    {
        DB::table('shopwired.orders')->where('external_id', self::ORDER_ID)->delete();
        parent::tearDown();
    }

    #[Test]
    public function a_refund_webhook_during_an_order_sync_does_not_fail_the_sync(): void
    {
        $repo = $this->app->make(OrderRepositoryInterface::class);
        $repo->save(OrderResponse::from(ShopwiredOrderPayload::order(self::ORDER_ID, 'PayPal'))->toDomain());
        $withRefund = OrderResponse::from([...ShopwiredOrderPayload::order(self::ORDER_ID, 'PayPal'), 'refunds' => [['id' => 77, 'name' => 'Damaged', 'value' => 5.0]]])->toDomain();

        $webhook = null;
        DB::listen(static function (QueryExecuted $query) use (&$webhook): void {
            if ($webhook !== null || ! \str_starts_with($query->sql, 'delete from "shopwired"."order_refunds"')) {
                return;
            }
            $webhook = new Process(['php', '-r', \sprintf(<<<'PHP'
                require 'vendor/autoload.php';
                $app = require 'bootstrap/app.php';
                $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
                $order = App\Infrastructure\Shopwired\Responses\OrderResponse::from([...Tests\Unit\Infrastructure\Shopwired\Fixtures\ShopwiredOrderPayload::order(%1$d, 'PayPal'), 'refunds' => [['id' => 77, 'name' => 'Damaged', 'value' => 5.0]]])->toDomain();
                $app->make(App\Application\Contracts\Shopwired\OrderRepositoryInterface::class)->addRefund(App\Domain\ValueObjects\IntId::from(%1$d), $order->refunds[0]);
                echo 'REFUND SAVED';
                PHP, self::ORDER_ID)], \base_path(), timeout: 15);
            $webhook->start();
            self::waitUntilBlockedByThisTransaction($webhook);
        });

        $error = null;
        try {
            $repo->save($withRefund);
        } catch (Throwable $e) {
            $error = $e::class;
        }
        self::assertInstanceOf(Process::class, $webhook);
        $webhook->wait();
        self::assertSame('REFUND SAVED', $webhook->getOutput() . $webhook->getErrorOutput());
        self::assertNull($error);
        self::assertSame(1, DB::table('shopwired.order_refunds')->where('order_external_id', self::ORDER_ID)->count());
    }

    private static function waitUntilBlockedByThisTransaction(Process $process): void
    {
        $deadline = \microtime(true) + 20;
        while (\microtime(true) < $deadline && $process->isRunning()
            && DB::scalar('SELECT count(*) FROM pg_locks WHERE NOT granted AND pg_backend_pid() = ANY(pg_blocking_pids(pid))') === 0) {
            \usleep(50_000);
        }
    }
}
