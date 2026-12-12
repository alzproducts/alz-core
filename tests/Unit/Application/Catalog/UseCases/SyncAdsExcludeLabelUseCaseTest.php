<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Catalog\UseCases;

use App\Application\Catalog\AdsExclude\AdsExcludeLabelChangeDTO;
use App\Application\Catalog\Enums\CustomLabelField;
use App\Application\Catalog\UseCases\SyncAdsExcludeLabelUseCase;
use App\Application\Contracts\Catalog\AdsExcludeLabelQueryRepositoryInterface;
use App\Application\Contracts\Catalog\CatalogSyncDispatcherInterface;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;
use DateTimeZone;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

#[CoversClass(SyncAdsExcludeLabelUseCase::class)]
final class SyncAdsExcludeLabelUseCaseTest extends TestCase
{
    private AdsExcludeLabelQueryRepositoryInterface&MockInterface $queryRepo;

    private CatalogSyncDispatcherInterface&MockInterface $dispatcher;

    private LoggerInterface&MockInterface $logger;

    private SyncAdsExcludeLabelUseCase $useCase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->queryRepo = Mockery::mock(AdsExcludeLabelQueryRepositoryInterface::class);
        $this->dispatcher = Mockery::mock(CatalogSyncDispatcherInterface::class);
        $this->logger = Mockery::mock(LoggerInterface::class);

        $this->useCase = new SyncAdsExcludeLabelUseCase($this->queryRepo, $this->dispatcher, $this->logger);
    }

    #[Test]
    public function it_judges_up_to_the_first_of_the_current_london_month(): void
    {
        $today = (new DateTimeImmutable('midnight first day of this month', new DateTimeZone('Europe/London')))->format(DATE_ATOM);

        $this->queryRepo->shouldReceive('findChanges')
            ->once()
            ->with(Mockery::on(static fn(DateTimeImmutable $day): bool => $day->format(DATE_ATOM) === $today))
            ->andReturn([]);
        $this->logger->shouldReceive('info')->once()->with('SyncAdsExcludeLabel: checking for drift');
        $this->logger->shouldReceive('info')->once()->with('SyncAdsExcludeLabel: no drift detected');
        $this->dispatcher->shouldNotReceive('dispatchLabelUpdate');

        $this->useCase->execute();
    }

    #[Test]
    public function it_tags_and_releases_custom_label_3_and_logs_both_counts(): void
    {
        $this->queryRepo->shouldReceive('findChanges')->once()->andReturn([
            new AdsExcludeLabelChangeDTO(IntId::from(1001), exclude: true),
            new AdsExcludeLabelChangeDTO(IntId::from(1002), exclude: false),
            new AdsExcludeLabelChangeDTO(IntId::from(1003), exclude: true),
        ]);
        $this->logger->shouldReceive('info')->once()->with('SyncAdsExcludeLabel: checking for drift');

        foreach ([1001 => 'Ads Exclude', 1002 => null, 1003 => 'Ads Exclude'] as $id => $value) {
            $this->dispatcher->shouldReceive('dispatchLabelUpdate')
                ->once()
                ->with(
                    Mockery::on(static fn(IntId $productId): bool => $productId->value === $id),
                    CustomLabelField::AdsExclude,
                    $value,
                );
        }

        $this->logger->shouldReceive('info')->once()->with('SyncAdsExcludeLabel: dispatched drift corrections', [
            'count' => 3,
            'tagged' => 2,
            'released' => 1,
        ]);

        $this->useCase->execute();
    }

    #[Test]
    public function custom_label_3_carries_the_ads_exclude_label(): void
    {
        self::assertSame('custom_label_3', CustomLabelField::AdsExclude->value);
    }
}
