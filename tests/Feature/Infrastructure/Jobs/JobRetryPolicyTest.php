<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Jobs;

use App\Application\Contracts\Conversion\CallTracking\CallTrackingCallRepositoryInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\Catalog\Product\ValueObjects\ProductView;
use App\Domain\Exceptions\Api\DatabaseUnavailableException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Catalog\SyncProductPopularityRankingSnapshotJob;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use App\Infrastructure\Jobs\Mixpanel\SyncGoogleAdsToMixpanelJob;
use App\Infrastructure\Jobs\Shopwired\UpdateShopwiredAddToSaleJob;
use DateTimeImmutable;
use Illuminate\Cache\RateLimiter;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Queue\Jobs\FakeJob;
use Mockery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use ReflectionProperty;
use Tests\Support\Jobs\SampleJobs;
use Tests\TestCase;

#[CoversClass(AbstractJob::class)]
#[CoversClass(RetryProfile::class)]
final class JobRetryPolicyTest extends TestCase
{
    /** @param class-string<AbstractJob> $class */
    #[Test]
    #[DataProviderExternal(SampleJobs::class, 'all')]
    public function a_wait_reply_counts_on_every_job_that_names_the_vendor(string $class, AdPlatform $platform): void
    {
        $this->letTheJobPastItsSkip($class);

        $vendors = SampleJobs::make($class, $platform)->vendors();

        foreach ($vendors as $vendor) {
            $before = self::failures($vendor);

            $delay = $this->failWith(SampleJobs::make($class, $platform), new ExternalServiceUnavailableException($vendor->serviceNames()[0], 20));

            self::assertSame($before + 1, self::failures($vendor));
            self::assertSame(SampleJobs::make($class, $platform)->retryProfile() === RetryProfile::Once ? null : 20, $delay);
        }

        foreach (Vendor::cases() as $vendor) {
            self::assertSame(\in_array($vendor, $vendors, true) ? 1 : 0, self::failures($vendor));
        }
    }

    #[Test]
    public function another_vendors_failure_is_never_counted(): void
    {
        $job = new SyncGoogleAdsToMixpanelJob(new DateTimeImmutable('2026-01-01'), new DateTimeImmutable('2026-01-02'));

        $this->failWith($job, new ExternalServiceUnavailableException('Google Ads'));

        self::assertSame(1, self::failures(Vendor::GoogleAds));
        self::assertSame(0, self::failures(Vendor::Mixpanel));
    }

    #[Test]
    public function a_database_timeout_is_a_counted_failure_of_a_job_that_calls_no_vendor(): void
    {
        self::assertNull($this->failWith(new SyncProductPopularityRankingSnapshotJob(), new DatabaseUnavailableException(10)));
    }

    /** @param class-string<AbstractJob> $class */
    #[Test]
    #[DataProviderExternal(SampleJobs::class, 'all')]
    public function every_job_is_queued_with_the_limits_of_its_profile(string $class, AdPlatform $platform): void
    {
        $this->freezeSecond();
        $job = SampleJobs::make($class, $platform);
        $payload = SampleJobs::queuedPayload($job);

        self::assertSame($job->retryProfile()->maxFailures(), $payload['maxExceptions']);
        self::assertSame(\implode(',', $job->retryProfile()->delays()), $payload['backoff']);
        self::assertTrue($payload['retryUntil'] === null ? $payload['maxTries'] > 0 : $payload['retryUntil'] > \now()->getTimestamp());
    }

    private static function failures(Vendor $vendor): int
    {
        return (int) \app(RateLimiter::class)->attempts('service_circuit_breaker:' . $vendor->value);
    }

    /**
     * @return int|null the seconds the job was released for, or null when the failure reached the queue worker
     */
    private function failWith(AbstractJob $job, ExternalServiceUnavailableException $failure): ?int
    {
        $job->withFakeQueueInteractions();
        self::assertInstanceOf(FakeJob::class, $job->job);

        try {
            new Pipeline(\app())->send($job)->through($job->middleware())->then(static fn(): never => throw $failure);
        } catch (ExternalServiceUnavailableException $e) {
            self::assertSame($failure, $e);

            return null;
        }

        return $job->job->releaseDelay;
    }

    /** @param class-string<AbstractJob> $class */
    private function letTheJobPastItsSkip(string $class): void
    {
        $view = new ReflectionClass(ProductView::class)->newInstanceWithoutConstructor();
        new ReflectionProperty(ProductView::class, 'hasAnySale')->setValue($view, $class === UpdateShopwiredAddToSaleJob::class);

        $products = Mockery::mock(ProductRepositoryInterface::class);
        $products->shouldReceive('findDetailedProductView')->andReturn($view);
        $this->app->instance(ProductRepositoryInterface::class, $products);

        $calls = Mockery::mock(CallTrackingCallRepositoryInterface::class);
        $calls->shouldReceive('isFullyProcessed')->andReturnFalse();
        $this->app->instance(CallTrackingCallRepositoryInterface::class, $calls);
    }
}
