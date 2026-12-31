<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\AdvancedTests;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Advanced\Runner\AdvancedTestsCommand;
use Tests\Advanced\Runner\AdvancedTestTypes;
use Tests\Advanced\Runner\JsonFile;
use Tests\Advanced\Runner\MutationSuite;
use Tests\Advanced\Runner\PropertySuite;
use Tests\Advanced\Runner\SuiteCatalogue;
use Tests\Advanced\Runner\SuiteMembershipCheck;
use Tests\Unit\Static\Support\TrackedFiles;
use Tests\Unit\Static\Support\TwoBranchMerge;

#[CoversNothing]
#[Group('repo-static')]
final class SuiteListTest extends TestCase
{
    #[Test]
    public function allowed_test_types_are_pinned(): void
    {
        self::assertSame(
            [
                'allowed' => [
                    'property-based' => '',
                    'stateful-property-based' => '',
                    'metamorphic' => '',
                    'differential' => '',
                    'mutation' => '',
                    'concurrency' => '',
                    'snapshot' => 'Fixed formats only, such as the payload sent to QuickBooks.',
                ],
                'later' => [
                    'fuzzing' => 'When nikic/php-fuzzer is shown to run on PHP 8.4.',
                    'contract' => 'When alz-core publishes a machine-readable API description.',
                    'pairwise' => 'When many options interact.',
                    'performance' => 'When slowness is reported.',
                ],
                'notAllowed' => ['deterministic-simulation', 'chaos', 'symbolic-execution', 'formal-methods'],
            ],
            JsonFile::read(self::root() . '/' . AdvancedTestTypes::FILE),
        );
    }

    #[Test]
    public function every_advanced_test_has_a_suite_of_an_allowed_type(): void
    {
        $files = TrackedFiles::list(self::root(), SuiteMembershipCheck::TEST_FILES);
        $catalogue = SuiteCatalogue::fromDirectory(self::root() . '/' . AdvancedTestsCommand::SUITES_DIRECTORY);
        $allowed = AdvancedTestTypes::allowed(self::root());

        self::assertSame([], SuiteMembershipCheck::violations($files, $catalogue, $allowed));
    }

    #[Test]
    public function a_test_file_with_no_suite_is_refused(): void
    {
        self::assertSame(
            ['advanced test file in no suite: tests/Advanced/UnlistedProperties.php'],
            SuiteMembershipCheck::violations(['tests/Advanced/PlantedProperties.php', 'tests/Advanced/UnlistedProperties.php'], self::plantedCatalogue(), ['fuzzing']),
        );
    }

    #[Test]
    public function a_suite_of_a_type_that_is_not_allowed_is_refused(): void
    {
        self::assertSame(
            ['suite of a type that is not allowed: planted (fuzzing)'],
            SuiteMembershipCheck::violations(['tests/Advanced/PlantedProperties.php'], self::plantedCatalogue(), AdvancedTestTypes::allowed(self::root())),
        );
    }

    #[Test]
    public function two_new_suites_merge_cleanly(): void
    {
        $suite = static fn(string $id): array => [
            "tests/Advanced/suites/{$id}.json" => \json_encode(self::plantedSuite(), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT),
        ];
        $repo = new TwoBranchMerge($suite('existing'));

        try {
            $merged = $repo->merge($suite('ours'), $suite('theirs'));
            $listed = self::ids(SuiteCatalogue::fromDirectory($repo->root . '/' . AdvancedTestsCommand::SUITES_DIRECTORY));
        } finally {
            $repo->remove();
        }

        self::assertTrue($merged);
        self::assertSame(['existing', 'ours', 'theirs'], $listed);
    }

    #[Test]
    public function mutation_suites_run_after_every_property_suite(): void
    {
        $mutation = ['order' => 1, 'type' => 'mutation', 'engine' => MutationSuite::ENGINE, 'makeTarget' => 'mutate-domain'];

        self::assertSame(['planted', 'mutants'], self::ids(SuiteCatalogue::fromDescriptions(['mutants' => $mutation, 'planted' => self::plantedSuite()])));
    }

    #[Test]
    public function suites_run_by_order_and_then_by_id(): void
    {
        $suite = self::plantedSuite();

        self::assertSame(
            ['first', 'a-tie', 'b-tie'],
            self::ids(SuiteCatalogue::fromDescriptions(['b-tie' => $suite, 'a-tie' => $suite, 'first' => [...$suite, 'order' => 9]])),
        );
    }

    /**
     * @return list<string>
     */
    private static function ids(SuiteCatalogue $catalogue): array
    {
        return \array_map(static fn(PropertySuite|MutationSuite $suite): string => $suite->id, $catalogue->select([]));
    }

    private static function plantedCatalogue(): SuiteCatalogue
    {
        return SuiteCatalogue::fromDescriptions(['planted' => self::plantedSuite()]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function plantedSuite(): array
    {
        return [
            'order' => 10,
            'type' => 'fuzzing',
            'engine' => PropertySuite::ENGINE,
            'cases' => 10,
            'files' => ['tests/Advanced/PlantedProperties.php'],
        ];
    }

    private static function root(): string
    {
        return \dirname(__DIR__, 4);
    }
}
