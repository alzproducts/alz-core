<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Jobs\Shopwired;

use App\Application\Shopwired\PricingUpdate\Results\FailedPriceUpdateResult;
use App\Application\Shopwired\PricingUpdate\Results\PriceUpdateResult;
use App\Application\Shopwired\PricingUpdate\UseCases\UpdateProductSellingPricesUseCase;
use App\Domain\Catalog\Product\ValueObjects\EarlierPrices;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Jobs\Shopwired\UpdateSellingPriceBatchJob;
use Illuminate\Cache\RateLimiter;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\RunsQueuedJobs;
use Tests\TestCase;

#[CoversClass(UpdateSellingPriceBatchJob::class)]
#[CoversClass(PriceUpdateResult::class)]
#[Group('bypass-finals')]
final class UpdateSellingPriceBatchJobTest extends TestCase
{
    use RunsQueuedJobs;

    private const string FAILURES = 'service_circuit_breaker:shopwired';

    private UpdateProductSellingPricesUseCase&MockInterface $useCase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeSecond();
        $this->useCase = Mockery::mock(UpdateProductSellingPricesUseCase::class);
        $this->app->instance(UpdateProductSellingPricesUseCase::class, $this->useCase);
    }

    #[Test]
    public function a_price_change_still_runs_after_five_holds(): void
    {
        $outage = self::failedBy(new ExternalServiceUnavailableException('Shopwired', 20));
        $this->useCase->expects('execute')->times(10)->andReturn($outage);

        for ($failure = 0; $failure < 10; ++$failure) {
            self::assertTrue($this->work(self::priceChange())->isReleased());
        }

        $queued = $this->work(self::priceChange());
        for ($hold = 1; $hold < 5; ++$hold) {
            self::assertTrue($queued->isReleased());
            $queued = $this->workAgain($queued);
        }
        self::assertTrue($queued->isReleased());

        $this->travel(20)->seconds();
        $this->useCase->expects('execute')->once()->andReturn(new PriceUpdateResult(total: 1, succeededSkus: [Sku::fromString('SKU-1')]));
        $queued = $this->workAgain($queued);

        self::assertSame(6, $queued->attempts());
        self::assertFalse($queued->isReleased());
        self::assertFalse($queued->hasFailed());
    }

    #[Test]
    public function only_a_failure_of_shopwireds_own_counts_against_it(): void
    {
        $refusal = new ExternalServiceUnavailableException('Shopwired', 10, refusedByOwnLimiter: true);
        $this->useCase->expects('execute')->twice()->andReturn(
            self::failedBy($refusal),
            self::failedBy($refusal, new ExternalServiceUnavailableException('Shopwired', 20)),
        );

        self::assertTrue($this->work(self::priceChange())->isReleased());
        self::assertSame(0, (int) \app(RateLimiter::class)->attempts(self::FAILURES));

        self::assertTrue($this->work(self::priceChange())->isReleased());
        self::assertSame(1, (int) \app(RateLimiter::class)->attempts(self::FAILURES));
    }

    private static function priceChange(): UpdateSellingPriceBatchJob
    {
        return new UpdateSellingPriceBatchJob(IntId::from(1), [], new EarlierPrices([]));
    }

    private static function failedBy(ExternalServiceUnavailableException ...$causes): PriceUpdateResult
    {
        return new PriceUpdateResult(total: 1, temporaryFailures: \array_values(\array_map(
            static fn(ExternalServiceUnavailableException $cause): FailedPriceUpdateResult => new FailedPriceUpdateResult(null, $cause->getMessage(), $cause),
            $causes,
        )));
    }
}
