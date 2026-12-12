<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Mixpanel\Services;

use App\Application\Contracts\MixpanelClientInterface;
use App\Application\Mixpanel\Services\MixpanelExistingOrderHashService;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use DateTimeImmutable;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(MixpanelExistingOrderHashService::class)]
final class MixpanelExistingOrderHashServiceTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    private MockInterface&MixpanelClientInterface $mixpanel;

    private MockInterface&LoggerInterface $logger;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->mixpanel = Mockery::mock(MixpanelClientInterface::class);
        $this->logger = Mockery::mock(LoggerInterface::class);
    }

    #[Test]
    public function a_short_range_is_read_in_one_call_reaching_back_a_day(): void
    {
        $this->expectExport('2026-11-04 10:00:00', '2026-11-06 18:00:00', ['hash-a', 'hash-b']);
        $this->logger->shouldNotReceive('info');
        $this->logger->shouldNotReceive('debug');

        $hashes = $this->service()->read(new DateTimeImmutable('2026-11-05 10:00:00'), new DateTimeImmutable('2026-11-06 18:00:00'));

        self::assertSame(['hash-a', 'hash-b'], $hashes);
    }

    #[Test]
    public function a_range_whose_lookback_spans_exactly_seven_days_stays_one_call(): void
    {
        $this->expectExport('2026-11-01 00:00:00', '2026-11-07 00:00:00', ['hash-a']);
        $this->logger->shouldNotReceive('info');

        $hashes = $this->service()->read(new DateTimeImmutable('2026-11-02 00:00:00'), new DateTimeImmutable('2026-11-07 00:00:00'));

        self::assertSame(['hash-a'], $hashes);
    }

    #[Test]
    public function a_long_range_is_read_in_seven_day_chunks_and_deduplicated(): void
    {
        $this->expectExport('2026-10-31 00:00:00', '2026-11-06 00:00:00', ['hash-a', 'hash-b']);
        $this->expectExport('2026-11-07 00:00:00', '2026-11-13 00:00:00', ['hash-b', 'hash-c']);
        $this->expectExport('2026-11-14 00:00:00', '2026-11-20 00:00:00', []);
        $this->logger->shouldReceive('info')->once()->with('Chunking Mixpanel export query', [
            'chunks' => 3,
            'from' => '2026-10-31 00:00:00',
            'to' => '2026-11-20 00:00:00',
        ]);
        $this->logger->shouldReceive('debug')->once()->with('Export chunk completed', [
            'chunk' => 1, 'of' => 3, 'hashes' => 2, 'from' => '2026-10-31 00:00:00', 'to' => '2026-11-06 00:00:00',
        ]);
        $this->logger->shouldReceive('debug')->once()->with('Export chunk completed', [
            'chunk' => 2, 'of' => 3, 'hashes' => 2, 'from' => '2026-11-07 00:00:00', 'to' => '2026-11-13 00:00:00',
        ]);
        $this->logger->shouldReceive('debug')->once()->with('Export chunk completed', [
            'chunk' => 3, 'of' => 3, 'hashes' => 0, 'from' => '2026-11-14 00:00:00', 'to' => '2026-11-20 00:00:00',
        ]);

        $hashes = $this->service()->read(new DateTimeImmutable('2026-11-01 00:00:00'), new DateTimeImmutable('2026-11-20 00:00:00'));

        self::assertSame(['hash-a', 'hash-b', 'hash-c'], $hashes);
    }

    #[Test]
    public function a_failed_chunk_stops_the_read(): void
    {
        $this->expectExport('2026-10-31 00:00:00', '2026-11-06 00:00:00', ['hash-a']);
        $this->mixpanel->shouldReceive('getExistingOrderHashes')->once()->ordered()
            ->andThrow(new ExternalServiceUnavailableException('Mixpanel'));
        $this->logger->shouldReceive('info')->once();
        $this->logger->shouldReceive('debug')->once();

        $this->expectException(ExternalServiceUnavailableException::class);

        $this->service()->read(new DateTimeImmutable('2026-11-01 00:00:00'), new DateTimeImmutable('2026-11-20 00:00:00'));
    }

    private function service(): MixpanelExistingOrderHashService
    {
        return new MixpanelExistingOrderHashService($this->mixpanel, $this->logger);
    }

    /**
     * @param list<string> $hashes
     */
    private function expectExport(string $from, string $to, array $hashes): void
    {
        $this->mixpanel->shouldReceive('getExistingOrderHashes')->once()->ordered()
            ->withArgs(static fn(DateTimeImmutable $f, DateTimeImmutable $t): bool
                => $f->format('Y-m-d H:i:s') === $from && $t->format('Y-m-d H:i:s') === $to)
            ->andReturn($hashes);
    }
}
