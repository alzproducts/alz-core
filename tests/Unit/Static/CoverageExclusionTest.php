<?php

declare(strict_types=1);

namespace Tests\Unit\Static;

use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Unit\Static\Support\CoverageExclusionCheck;

#[CoversNothing]
#[Group('repo-static')]
final class CoverageExclusionTest extends TestCase
{
    #[Test]
    public function every_excluded_file_exists_and_is_excluded_by_every_coverage_config(): void
    {
        $this->assertSame([], CoverageExclusionCheck::violations(
            static fn(string $path): string => File::get(\base_path($path)),
            static fn(string $path): bool => File::exists(\base_path($path)),
        ));
    }

    #[Test]
    public function missing_files_and_missing_copies_fail(): void
    {
        $configs = [
            'phpunit.xml' => '<file>app/Domain/Kept.php</file><file>app/Models/User.php</file><file>app/Domain/Gone.php</file>',
            'phpunit-domain.xml' => '<file>./app/Domain/Kept.php</file>',
            'phpunit-app.xml' => '<file>app/Application/OneConfig.php</file>',
            'codecov.yml' => "ignore:\n  - \"app/Domain/Kept.php\"\n  - \"**/*Event.php\"\n",
        ];

        $this->assertSame(
            [
                'app/Application/OneConfig.php is excluded elsewhere but not in phpunit.xml',
                'app/Application/OneConfig.php is excluded elsewhere but not in codecov.yml',
                'app/Domain/Gone.php is excluded but does not exist; delete the entry',
            ],
            CoverageExclusionCheck::violations(
                static fn(string $path): string => $configs[$path],
                static fn(string $path): bool => $path !== 'app/Domain/Gone.php',
            ),
        );
    }

    #[Test]
    public function configs_with_no_excluded_file_fail_closed(): void
    {
        $this->assertSame(
            ['no config excludes a file: the parser no longer matches'],
            CoverageExclusionCheck::violations(static fn(string $path): string => '', static fn(string $path): bool => true),
        );
    }
}
