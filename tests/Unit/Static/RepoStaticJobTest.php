<?php

declare(strict_types=1);

namespace Tests\Unit\Static;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Unit\Static\Support\RepoStaticJobCheck;
use Tests\Unit\Static\Support\TrackedFiles;

#[CoversNothing]
#[Group('repo-static')]
final class RepoStaticJobTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, list<string>}> text replaced in ci.yml, its replacement, violations
     */
    public static function workflows(): iterable
    {
        yield 'as committed' => ['', '', []];
        yield 'no job runs the group' => ['--group=repo-static', '--group=other', ['no CI job runs the repo-static group']];
        yield 'two jobs run the group' => [' --exclude-group=repo-static', '', ['more than one CI job runs the repo-static group: tests, script-tests']];
    }

    /**
     * @param list<string> $violations
     */
    #[Test]
    #[DataProvider('workflows')]
    public function every_repo_static_test_runs_in_exactly_one_ci_job(string $search, string $replacement, array $violations): void
    {
        $workflow = TrackedFiles::reader(\dirname(__DIR__, 3))(RepoStaticJobCheck::WORKFLOW);

        $this->assertSame($violations, RepoStaticJobCheck::violations(\str_replace($search, $replacement, $workflow)));
    }
}
