<?php

declare(strict_types=1);

namespace Tests\Feature\Application\AdSpend;

use App\Application\AdSpend\Services\ProductSpendClientResolverService;
use App\Application\AdSpend\UseCases\SyncAdProductDailySpendUseCase;
use App\Application\Contracts\AdSpend\AdProductDailySpendRepositoryInterface;
use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\UnexpectedApiResultException;
use App\Domain\ValueObjects\DateRange;
use App\Infrastructure\GoogleAds\GoogleAdsProductSpendClient;
use App\Infrastructure\GoogleAds\GoogleAdsReportRateLimiter;
use App\Infrastructure\GoogleAds\GoogleAdsTransport;
use DateTimeImmutable;
use Google\Ads\GoogleAds\V25\Common\Metrics;
use Google\Ads\GoogleAds\V25\Common\Segments;
use Google\Ads\GoogleAds\V25\Resources\Campaign;
use Google\Ads\GoogleAds\V25\Resources\Customer;
use Google\Ads\GoogleAds\V25\Services\GoogleAdsRow;
use Google\ApiCore\PagedListResponse;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Log;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Real Google client and use case; the transport, limiter and repository are doubles.
 */
#[CoversClass(SyncAdProductDailySpendUseCase::class)]
#[CoversClass(GoogleAdsProductSpendClient::class)]
#[Group('bypass-finals')]
final class ProductSpendTimeZoneGuardTest extends TestCase
{
    private AdProductDailySpendRepositoryInterface&MockInterface $repository;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = Mockery::mock(AdProductDailySpendRepositoryInterface::class);
        $this->app->instance(AdProductDailySpendRepositoryInterface::class, $this->repository);
    }

    #[Test]
    public function an_account_outside_london_time_fails_naming_its_time_zone_without_writing_rows(): void
    {
        $this->repository->shouldNotReceive('replaceRange');
        $loggedZones = [];
        Log::listen(static function (MessageLogged $log) use (&$loggedZones): void {
            if ($log->level === 'error') {
                $loggedZones[] = $log->context['account_time_zone'] ?? null;
            }
        });

        try {
            $this->syncFromAccountIn('America/New_York');
            self::fail('Expected UnexpectedApiResultException');
        } catch (UnexpectedApiResultException $e) {
            $this->assertStringContainsString('America/New_York', $e->reason);
        }

        $this->assertSame(['America/New_York'], $loggedZones);
    }

    #[Test]
    public function an_account_in_london_time_stores_its_rows(): void
    {
        $this->repository->shouldReceive('replaceRange')->once()->withArgs(
            static fn(AdPlatform $platform, DateRange $range, array $rows): bool => \array_column($rows, 'productItemId') === ['fetched-1'],
        );

        $this->syncFromAccountIn('Europe/London');
    }

    #[Test]
    public function an_account_without_a_time_zone_fails_without_writing_rows(): void
    {
        $this->repository->shouldNotReceive('replaceRange');

        try {
            $this->syncFromAccountIn('');
            self::fail('Expected InvalidApiResponseException');
        } catch (InvalidApiResponseException $e) {
            $this->assertStringContainsString('customer.time_zone', $e->detail);
        }
    }

    private function syncFromAccountIn(string $timeZone): void
    {
        $transport = Mockery::mock(GoogleAdsTransport::class);
        $transport->shouldReceive('search')->andReturnUsing(static fn(string $query): PagedListResponse => self::paged(
            \str_contains($query, 'customer.time_zone')
                ? new GoogleAdsRow()->setCustomer(new Customer()->setTimeZone($timeZone))
                : self::spendRow(),
        ));
        $limiter = Mockery::mock(GoogleAdsReportRateLimiter::class);
        $limiter->shouldReceive('acquire');
        $this->app->instance(
            ProductSpendClientResolverService::class,
            new ProductSpendClientResolverService([new GoogleAdsProductSpendClient($transport, $limiter)]),
        );

        $this->app->make(SyncAdProductDailySpendUseCase::class)
            ->execute(AdPlatform::Google, DateRange::singleDay(new DateTimeImmutable('2026-11-03')));
    }

    private static function spendRow(): GoogleAdsRow
    {
        return new GoogleAdsRow()
            ->setCampaign(new Campaign()->setId(111))
            ->setMetrics(new Metrics()->setCostMicros(2_500_000)->setClicks(4)->setImpressions(90))
            ->setSegments(new Segments()->setDate('2026-11-03')->setProductItemId('fetched-1'));
    }

    private static function paged(GoogleAdsRow $row): PagedListResponse
    {
        $response = Mockery::mock(PagedListResponse::class);
        $response->shouldReceive('iterateAllElements')->andReturn([$row]);

        return $response;
    }
}
