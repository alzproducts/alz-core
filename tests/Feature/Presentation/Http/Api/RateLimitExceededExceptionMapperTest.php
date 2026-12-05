<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\Api;

use App\Presentation\Http\Api\RateLimitExceededExceptionMapper;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Mockery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

#[CoversClass(RateLimitExceededExceptionMapper::class)]
final class RateLimitExceededExceptionMapperTest extends TestCase
{
    #[Test]
    public function the_exception_handler_never_reports_a_throttle_exception(): void
    {
        self::assertFalse($this->app->make(ExceptionHandler::class)->shouldReport(new ThrottleRequestsException()));
    }

    #[Test]
    public function a_throttled_request_logs_to_the_security_channel_and_keeps_the_default_429(): void
    {
        Route::get('/api/_test/throttled', static fn(): string => 'ok')->middleware('throttle:1,1');
        $security = Mockery::spy(LoggerInterface::class);
        Log::partialMock()->shouldReceive('channel')->with('security')->andReturn($security);

        $this->getJson('/api/_test/throttled')->assertOk();
        $this->getJson('/api/_test/throttled')->assertTooManyRequests();

        $security->shouldHaveReceived('warning')->with('Rate limit exceeded', Mockery::on(
            static fn(array $context): bool => $context['event'] === 'rate_limit.exceeded' && $context['path'] === 'api/_test/throttled',
        ))->once();
    }
}
