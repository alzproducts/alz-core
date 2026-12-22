<?php

declare(strict_types=1);

namespace Tests\Unit\Static;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Unit\Static\Support\TrackedFiles;
use Tests\Unit\Static\Support\UniqueJobAssertionCheck;

#[CoversNothing]
#[Group('repo-static')]
final class UniqueJobAssertionTest extends TestCase
{
    #[Test]
    public function no_test_asserts_a_push_of_a_should_be_unique_job(): void
    {
        $root = \base_path();
        $paths = \array_values(\array_filter(
            TrackedFiles::list($root, 'tests'),
            static fn(string $path): bool => \str_ends_with($path, '.php'),
        ));

        $isUnique = static fn(string $class): bool => \class_exists($class) && \is_subclass_of($class, ShouldBeUnique::class);

        $this->assertSame([], UniqueJobAssertionCheck::violations($paths, TrackedFiles::reader($root), $isUnique));
    }

    #[Test]
    public function imported_aliased_qualified_and_queue_named_assertions_are_reported(): void
    {
        $files = [
            'tests/PlantedTest.php' => <<<'PHP'
                <?php
                namespace Tests\Planted; // £€ multibyte before the offsets
                use App\Jobs\UniqueJob;
                use App\Jobs\OtherUniqueJob as Aliased;
                Queue::assertPushed(UniqueJob::class);
                Bus::assertDispatched(
                    Aliased::class,
                    static fn(): bool => true,
                );
                Queue::assertPushedOn('high', \App\Jobs\UniqueJob::class);
                Queue::assertPushed(LocalUniqueJob::class, 2);
                Queue::assertPushed(App\Jobs\PlainJob::class);
                Queue::assertNotPushed(UniqueJob::class);
                PHP,
        ];

        $unique = ['App\Jobs\UniqueJob', 'App\Jobs\OtherUniqueJob', 'Tests\Planted\LocalUniqueJob'];

        $this->assertSame(
            [
                $this->violation(5, 'App\Jobs\UniqueJob'),
                $this->violation(7, 'App\Jobs\OtherUniqueJob'),
                $this->violation(10, 'App\Jobs\UniqueJob'),
                $this->violation(11, 'Tests\Planted\LocalUniqueJob'),
            ],
            UniqueJobAssertionCheck::violations(
                \array_keys($files),
                static fn(string $path): string => $files[$path],
                static fn(string $class): bool => \in_array($class, $unique, true),
            ),
        );
    }

    #[Test]
    public function an_empty_listing_fails_closed(): void
    {
        $this->assertSame(
            ['the file listing is empty'],
            UniqueJobAssertionCheck::violations([], static fn(string $path): string => '', static fn(string $class): bool => true),
        );
    }

    private function violation(int $line, string $class): string
    {
        return \sprintf('tests/PlantedTest.php:%d asserts a push of ShouldBeUnique %s; %s', $line, $class, UniqueJobAssertionCheck::FIX);
    }
}
