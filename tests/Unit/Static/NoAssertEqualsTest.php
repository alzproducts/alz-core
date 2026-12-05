<?php

declare(strict_types=1);

namespace Tests\Unit\Static;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Unit\Static\Support\NoAssertEqualsCheck;
use Tests\Unit\Static\Support\TrackedFiles;

/**
 * PHPStan skips tests/, so the ban on `assertEquals()` reaches it through this scan.
 */
#[CoversNothing]
#[Group('repo-static')]
final class NoAssertEqualsTest extends TestCase
{
    #[Test]
    public function no_test_calls_assert_equals(): void
    {
        $root = \base_path();
        $paths = TrackedFiles::list($root, ...NoAssertEqualsCheck::SCOPE_DIRECTORIES);

        $this->assertSame([], NoAssertEqualsCheck::violations($paths, TrackedFiles::reader($root)));
    }

    #[Test]
    public function loose_assertions_fail_with_the_fix(): void
    {
        $call = NoAssertEqualsCheck::CALL;
        $files = [
            'tests/PlantedTest.php' => "<?php\n\$this->{$call}1, \$a);\n// \$this->{$call}1, \$a) in a comment\nself::{$call}1, \$a);\n\$this->assertSame(1, \$a);\n\$this->assertEqualsCanonicalizing([], \$a);\n",
            'app/Skipped.php' => "<?php\n\$this->{$call}1, \$a);\n",
        ];

        $this->assertSame(
            [
                'tests/PlantedTest.php:2 calls the loose equality assertion; ' . NoAssertEqualsCheck::FIX,
                'tests/PlantedTest.php:4 calls the loose equality assertion; ' . NoAssertEqualsCheck::FIX,
            ],
            NoAssertEqualsCheck::violations(\array_keys($files), static fn(string $path): string => $files[$path]),
        );
    }

    #[Test]
    public function an_empty_listing_fails_closed(): void
    {
        $this->assertSame(['the file listing is empty'], NoAssertEqualsCheck::violations([], static fn(string $path): string => ''));
    }
}
