<?php

declare(strict_types=1);

namespace Tests\Unit\Static;

use App\Infrastructure\Jobs\Middleware\HandleApiExceptions;
use App\Infrastructure\Jobs\QuickBooks\UpdateQuickBooksConnectionTokenJob;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Tests\TestCase;

/**
 * ADR-0024: a job that can post a QuickBooks document runs once. Every job under Jobs/QuickBooks is in scope
 * unless it is listed in NON_POSTING.
 */
#[CoversNothing]
final class QuickBooksPostingJobsRunOnceTest extends TestCase
{
    private const string JOBS_DIR = __DIR__ . '/../../../app/Infrastructure/Jobs/QuickBooks';

    /** Jobs that never post a document to QuickBooks. */
    private const array NON_POSTING = [UpdateQuickBooksConnectionTokenJob::class];

    /** @return iterable<string, array{class-string}> */
    public static function postingJobs(): iterable
    {
        foreach (\glob(self::JOBS_DIR . '/*Job.php') ?: [] as $path) {
            /** @var class-string $class */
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

    /** @param class-string $class */
    #[Test]
    #[DataProvider('postingJobs')]
    public function a_posting_job_is_tried_once(string $class): void
    {
        $tries = new ReflectionClass($class)->getProperty('tries');

        $this->assertSame(1, $tries->getDefaultValue(), "{$class} must set \$tries = 1 (ADR-0024).");
    }

    /** @param class-string $class */
    #[Test]
    #[DataProvider('postingJobs')]
    public function a_posting_job_never_releases_itself(string $class): void
    {
        $source = (string) \file_get_contents((string) new ReflectionClass($class)->getFileName());

        $this->assertDoesNotMatchRegularExpression('/->release\s*\(/', $source, "{$class} must not call release() (ADR-0024).");
        $this->assertStringNotContainsString(
            'HandleApiExceptions',
            $source,
            "{$class} must not use HandleApiExceptions, which releases on a transient failure (ADR-0024).",
        );
    }

    /** @param class-string $class */
    #[Test]
    #[DataProvider('postingJobs')]
    public function a_posting_jobs_middleware_never_releases(string $class): void
    {
        $job = new ReflectionClass($class)->newInstanceWithoutConstructor();

        foreach ($job->middleware() as $middleware) {
            $this->assertNotInstanceOf(HandleApiExceptions::class, $middleware, "{$class} (ADR-0024).");
        }
    }
}
