<?php

declare(strict_types=1);

namespace Tests\Unit\Static;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Unit\Static\Support\PhpStanIgnoreReasonCheck;
use Tests\Unit\Static\Support\TrackedFiles;

/**
 * Inline PHPStan suppressions carry a parenthesised reason; the `-line` and `-next-line` variants take none from PHPStan itself,
 * so the reason there is the parenthesised text after the identifier.
 */
#[CoversNothing]
#[Group('repo-static')]
final class PhpStanIgnoreReasonTest extends TestCase
{
    #[Test]
    public function every_inline_suppression_carries_a_reason(): void
    {
        $root = \base_path();
        $paths = TrackedFiles::list($root, ...PhpStanIgnoreReasonCheck::SCOPE_DIRECTORIES);

        $this->assertSame([], PhpStanIgnoreReasonCheck::violations($paths, TrackedFiles::reader($root)));
    }

    #[Test]
    public function suppressions_without_a_reason_fail_with_the_fix(): void
    {
        $tag = PhpStanIgnoreReasonCheck::TAG;
        $files = [
            'app/Planted.php' => "<?php\n\$a = 1; // {$tag} assign.propertyType\n\$b = 2; // {$tag} assign.propertyType (valid at runtime)\n",
            'tests/PlantedTest.php' => "<?php\n// {$tag}-next-line argument.type\n// {$tag}-line ()\n// {$tag}-next-line argument.type (reason)\n",
            'vendor/Skipped.php' => "<?php\n// {$tag} x\n",
            'app/notes.md' => "// {$tag} x\n",
        ];

        $this->assertSame(
            [
                'app/Planted.php:2 has no reason; ' . PhpStanIgnoreReasonCheck::FIX,
                'tests/PlantedTest.php:2 has no reason; ' . PhpStanIgnoreReasonCheck::FIX,
                'tests/PlantedTest.php:3 has no reason; ' . PhpStanIgnoreReasonCheck::FIX,
            ],
            PhpStanIgnoreReasonCheck::violations(\array_keys($files), static fn(string $path): string => $files[$path]),
        );
    }

    #[Test]
    public function the_failure_message_states_the_fix(): void
    {
        $this->assertStringContainsString('@phpstan-ignore <identifier> (<reason>)', PhpStanIgnoreReasonCheck::FIX);
    }

    #[Test]
    public function an_empty_listing_fails_closed(): void
    {
        $this->assertSame(['the file listing is empty'], PhpStanIgnoreReasonCheck::violations([], static fn(string $path): string => ''));
    }
}
