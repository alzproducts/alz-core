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
    public function every_advanced_test_has_a_suite_row_of_an_allowed_type(): void
    {
        $files = TrackedFiles::list(self::root(), SuiteMembershipCheck::TEST_FILES);
        $catalogue = SuiteCatalogue::fromFile(self::root() . '/' . AdvancedTestsCommand::SUITES_FILE);
        $allowed = AdvancedTestTypes::allowed(self::root());

        self::assertSame([], SuiteMembershipCheck::violations($files, $catalogue, $allowed));
        self::assertSame(
            ['advanced test file in no suite: tests/Advanced/UnlistedProperties.php'],
            SuiteMembershipCheck::violations([...$files, 'tests/Advanced/UnlistedProperties.php'], $catalogue, $allowed),
        );
        self::assertSame(
            ['suite of a type that is not allowed: planted (fuzzing)'],
            SuiteMembershipCheck::violations(['tests/Advanced/PlantedProperties.php'], self::plantedCatalogue(), $allowed),
        );
    }

    #[Test]
    public function mutation_suites_run_after_every_property_suite(): void
    {
        $suites = SuiteCatalogue::fromArray(['suites' => [
            ['id' => 'mutants', 'type' => 'mutation', 'engine' => MutationSuite::ENGINE, 'makeTarget' => 'mutate-domain'],
            self::plantedRow(),
        ]])->select([]);

        self::assertSame(['planted', 'mutants'], \array_map(static fn(PropertySuite|MutationSuite $suite): string => $suite->id, $suites));
    }

    private static function plantedCatalogue(): SuiteCatalogue
    {
        return SuiteCatalogue::fromArray(['suites' => [self::plantedRow()]]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function plantedRow(): array
    {
        return [
            'id' => 'planted',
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
