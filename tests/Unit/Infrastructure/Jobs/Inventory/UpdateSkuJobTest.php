<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Jobs\Inventory;

use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Inventory\Commands\UpdateSkuCommand;
use App\Domain\Inventory\Enums\SkuUpdateReason;
use App\Infrastructure\Jobs\Inventory\UpdateSkuJob;
use Illuminate\Pipeline\Pipeline;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(UpdateSkuJob::class)]
final class UpdateSkuJobTest extends TestCase
{
    /** @var list<string> */
    private array $ran = [];

    #[Test]
    public function a_second_sku_update_waits_for_the_running_one_then_runs_after_it(): void
    {
        $first = new UpdateSkuJob(UpdateSkuCommand::generated('OLD-1', SkuUpdateReason::Other))->withFakeQueueInteractions();
        $second = new UpdateSkuJob(UpdateSkuCommand::provided('OLD-2', Sku::fromString('NEW-2'), SkuUpdateReason::ShortenLongSku))->withFakeQueueInteractions();

        $this->runThroughMiddleware($first, function () use ($second): void {
            $this->runThroughMiddleware($second);
        });

        self::assertSame(['OLD-1'], $this->ran);
        $second->assertReleased();
        $first->assertNotReleased();

        $retry = new UpdateSkuJob($second->command)->withFakeQueueInteractions();
        $this->runThroughMiddleware($retry);

        self::assertSame(['OLD-1', 'OLD-2'], $this->ran);
        $retry->assertNotReleased();
    }

    /**
     * Runs the job through its own middleware, as a worker does, recording that its body ran.
     *
     * @param (callable(): void)|null $whileRunning
     */
    private function runThroughMiddleware(UpdateSkuJob $job, ?callable $whileRunning = null): void
    {
        new Pipeline(\app())
            ->send($job)
            ->through($job->middleware())
            ->then(function (UpdateSkuJob $job) use ($whileRunning): void {
                $this->ran[] = $job->command->oldSku;

                if ($whileRunning !== null) {
                    $whileRunning();
                }
            });
    }
}
