<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Jobs\AdSpend;

use App\Application\Conversion\Enums\AdPlatform;
use App\Infrastructure\Jobs\AdSpend\SyncAdProductDailySpendJob;
use Closure;
use DateTimeImmutable;
use Illuminate\Pipeline\Pipeline;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The second job runs from inside the first job's middleware stack, so the first still holds its lock.
 */
#[CoversClass(SyncAdProductDailySpendJob::class)]
final class SyncAdProductDailySpendJobOverlapTest extends TestCase
{
    #[Test]
    public function a_second_job_for_the_same_platform_is_released_without_syncing(): void
    {
        $first = self::job(AdPlatform::Google, '2026-10-01');
        $second = self::job(AdPlatform::Google, '2026-11-01');
        $secondSynced = false;

        $this->runThroughMiddleware($first, function () use ($second, &$secondSynced): void {
            $this->runThroughMiddleware($second, static function () use (&$secondSynced): void {
                $secondSynced = true;
            });
        });

        self::assertFalse($secondSynced);
        $second->assertReleased(delay: 60);
        $first->assertNotReleased();
    }

    #[Test]
    public function a_job_for_the_other_platform_syncs_while_the_first_holds_its_lock(): void
    {
        $google = self::job(AdPlatform::Google, '2026-10-01');
        $bing = self::job(AdPlatform::Bing, '2026-10-01');
        $bingSynced = false;

        $this->runThroughMiddleware($google, function () use ($bing, &$bingSynced): void {
            $this->runThroughMiddleware($bing, static function () use (&$bingSynced): void {
                $bingSynced = true;
            });
        });

        self::assertTrue($bingSynced);
        $bing->assertNotReleased();
    }

    #[Test]
    public function the_lock_is_free_again_once_the_first_job_finishes(): void
    {
        $next = self::job(AdPlatform::Google, '2026-11-01');
        $nextSynced = false;

        $this->runThroughMiddleware(self::job(AdPlatform::Google, '2026-10-01'), static function (): void {});
        $this->runThroughMiddleware($next, static function () use (&$nextSynced): void {
            $nextSynced = true;
        });

        self::assertTrue($nextSynced);
        $next->assertNotReleased();
    }

    private static function job(AdPlatform $platform, string $day): SyncAdProductDailySpendJob
    {
        return new SyncAdProductDailySpendJob($platform, new DateTimeImmutable($day), new DateTimeImmutable($day))
            ->withFakeQueueInteractions();
    }

    private function runThroughMiddleware(SyncAdProductDailySpendJob $job, Closure $sync): void
    {
        new Pipeline($this->app)->send($job)->through($job->middleware())->then($sync);
    }
}
