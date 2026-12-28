<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\ClaimedActions;

use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\ContactSubmission\ValueObjects\ActionAttempts;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\ContactForm\ProcessContactSubmissionJob;
use App\Infrastructure\Jobs\Conversion\CallTracking\ProcessCallLeadConversionJob;
use App\Infrastructure\Jobs\Conversion\ProcessLeadConversionJob;
use App\Infrastructure\Jobs\Conversion\ProcessQuoteConversionJob;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\Jobs\SampleJobs;
use Tests\TestCase;

#[CoversClass(ProcessContactSubmissionJob::class)]
#[CoversClass(ProcessLeadConversionJob::class)]
#[CoversClass(ProcessQuoteConversionJob::class)]
#[CoversClass(ProcessCallLeadConversionJob::class)]
final class ClaimedActionJobsTest extends TestCase
{
    private const int RETRY_WINDOW_SECONDS = 14 * 60 * 60;

    /**
     * @return iterable<string, array{AbstractJob}>
     */
    public static function jobs(): iterable
    {
        yield 'HelpScout conversation' => [new ProcessContactSubmissionJob('submission', 'action')];
        yield 'lead conversion' => [new ProcessLeadConversionJob('submission', 'action', AdPlatform::Google)];
        yield 'quote conversion' => [
            new ProcessQuoteConversionJob('submission', 'action', 100.0, '2026-06-01T12:00:00+00:00', AdPlatform::Google),
        ];
        yield 'call lead conversion' => [new ProcessCallLeadConversionJob('visit', 'action', '+447911123456', AdPlatform::Google)];
    }

    #[Test]
    #[DataProvider('jobs')]
    public function a_claimed_action_job_retries_for_as_long_as_its_action_does(AbstractJob $job): void
    {
        $this->freezeSecond();
        $payload = SampleJobs::queuedPayload($job);

        $actionDelays = \array_map(
            static fn(int $attempt): int => new ActionAttempts($attempt)->retryDelay(null),
            \range(1, ActionAttempts::LIMIT - 1),
        );

        self::assertSame(ActionAttempts::LIMIT, $payload['maxTries']);
        self::assertSame(ActionAttempts::LIMIT, $payload['maxExceptions']);
        self::assertSame(\implode(',', $actionDelays), $payload['backoff']);
        self::assertSame(\now()->getTimestamp() + self::RETRY_WINDOW_SECONDS, $payload['retryUntil']);
        self::assertLessThan(self::RETRY_WINDOW_SECONDS, \array_sum($actionDelays));
    }
}
