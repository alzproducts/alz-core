<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Jobs\Middleware;

use App\Domain\Exceptions\Api\DatabaseUnavailableException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Middleware\FailOnPermanentFailures;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(FailOnPermanentFailures::class)]
final class FailOnPermanentFailuresTest extends TestCase
{
    private FailOnPermanentFailures $middleware;

    private MockInterface $mockJob;

    protected function setUp(): void
    {
        parent::setUp();

        $this->middleware = new FailOnPermanentFailures();
        $this->mockJob = Mockery::mock(AbstractJob::class);
    }

    #[Test]
    public function it_passes_through_when_no_exception_occurs(): void
    {
        $called = false;

        $this->mockJob->shouldNotReceive('fail');

        $this->middleware->handle($this->mockJob, static function () use (&$called): void {
            $called = true;
        });

        $this->assertTrue($called);
    }

    #[Test]
    public function it_fails_job_on_permanent_infrastructure_exception(): void
    {
        $exception = new DatabaseOperationFailedException('insert', 'constraint violation');

        $this->mockJob->shouldReceive('fail')
            ->once()
            ->with($exception);

        $this->middleware->handle($this->mockJob, static function () use ($exception): void {
            throw $exception;
        });
    }

    #[Test]
    public function a_database_outage_is_thrown_on(): void
    {
        $this->mockJob->shouldNotReceive('fail');

        $this->expectException(DatabaseUnavailableException::class);

        $this->middleware->handle($this->mockJob, static fn(): never => throw new DatabaseUnavailableException(retryAfter: 30));
    }

    #[Test]
    public function it_lets_record_not_found_exception_bubble_to_worker(): void
    {
        $exception = new RecordNotFoundException('ProductVariation', 12345);

        $this->mockJob->shouldNotReceive('fail');

        $this->expectException(RecordNotFoundException::class);

        $this->middleware->handle($this->mockJob, static function () use ($exception): void {
            throw $exception;
        });
    }
}
