<?php

declare(strict_types=1);

namespace Tests\Unit\Static;

use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Middleware\HandleApiExceptions;
use App\Infrastructure\Jobs\QuickBooks\UpdateQuickBooksRefreshTokenBeforeExpiryJob;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Tests\Support\Jobs\SampleJobs;
use Tests\TestCase;

#[CoversNothing]
final class QuickBooksPostingJobsRunOnceTest extends TestCase
{
    private const string JOBS_DIR = __DIR__ . '/../../../app/Infrastructure/Jobs/QuickBooks';

    private const array NON_POSTING = [UpdateQuickBooksRefreshTokenBeforeExpiryJob::class];

    /** @return iterable<string, array{class-string<AbstractJob>}> */
    public static function postingJobs(): iterable
    {
        foreach (\glob(self::JOBS_DIR . '/*Job.php') ?: [] as $path) {
            /** @var class-string<AbstractJob> $class */
            $class = 'App\\Infrastructure\\Jobs\\QuickBooks\\' . \basename($path, '.php');
            if (! \in_array($class, self::NON_POSTING, true)) {
                yield \basename($path, '.php') => [$class];
            }
        }
    }

    #[Test]
    public function the_scan_finds_the_posting_jobs(): void
    {
        $this->assertGreaterThanOrEqual(3, \iterator_count(self::postingJobs()));
    }

    /** @param class-string<AbstractJob> $class */
    #[Test]
    #[DataProvider('postingJobs')]
    public function a_posting_job_is_tried_once(string $class): void
    {
        $payload = SampleJobs::queuedPayload(SampleJobs::make($class));

        $this->assertSame([1, null], [$payload['maxTries'], $payload['retryUntil']], $class);
    }

    /** @param class-string<AbstractJob> $class */
    #[Test]
    #[DataProvider('postingJobs')]
    public function a_posting_job_never_releases_itself(string $class): void
    {
        $source = (string) \file_get_contents((string) new ReflectionClass($class)->getFileName());

        $this->assertDoesNotMatchRegularExpression('/->release\s*\(/', $source, "{$class} must not call release().");
        $this->assertStringNotContainsString(
            'HandleApiExceptions',
            $source,
            "{$class} must not use HandleApiExceptions, which releases on a transient failure.",
        );
    }

    /** @param class-string<AbstractJob> $class */
    #[Test]
    #[DataProvider('postingJobs')]
    public function a_posting_jobs_middleware_never_releases(string $class): void
    {
        foreach (SampleJobs::make($class)->middleware() as $middleware) {
            $this->assertNotInstanceOf(HandleApiExceptions::class, $middleware, "{$class}.");
        }
    }
}
