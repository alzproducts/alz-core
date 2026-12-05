<?php

declare(strict_types=1);

namespace Tests\Unit\Static;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Unit\Static\Support\FakerFactoryCreateCheck;
use Tests\Unit\Static\Support\TrackedFiles;

/**
 * PHPStan skips tests/, so the ban on the Faker factory reaches it through this scan.
 */
#[CoversNothing]
#[Group('repo-static')]
final class FakerFactoryCreateTest extends TestCase
{
    #[Test]
    public function no_test_uses_the_faker_factory(): void
    {
        $root = \base_path();
        $paths = TrackedFiles::list($root, ...FakerFactoryCreateCheck::SCOPE_DIRECTORIES);

        $this->assertSame([], FakerFactoryCreateCheck::violations($paths, TrackedFiles::reader($root)));
    }

    #[Test]
    public function the_factory_fails_with_the_fix(): void
    {
        $factory = FakerFactoryCreateCheck::FACTORY;
        $files = [
            'tests/PlantedTest.php' => "<?php\nuse {$factory} as Faker;\n// {$factory}::create() in a comment\n\$a = \\{$factory}::create('en_GB');\n",
            'app/Skipped.php' => "<?php\nuse {$factory};\n",
        ];

        $this->assertSame(
            [
                'tests/PlantedTest.php:2 uses the Faker factory; ' . FakerFactoryCreateCheck::FIX,
                'tests/PlantedTest.php:4 uses the Faker factory; ' . FakerFactoryCreateCheck::FIX,
            ],
            FakerFactoryCreateCheck::violations(\array_keys($files), static fn(string $path): string => $files[$path]),
        );
    }

    #[Test]
    public function an_empty_listing_fails_closed(): void
    {
        $this->assertSame(['the file listing is empty'], FakerFactoryCreateCheck::violations([], static fn(string $path): string => ''));
    }
}
