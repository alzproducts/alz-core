<?php

declare(strict_types=1);

namespace Tests\Advanced\Runner;

final class SuiteMembershipCheck
{
    public const string TEST_FILES = 'tests/Advanced/*Properties.php';

    /**
     * @param list<string> $files repo-relative advanced test files
     * @param list<string> $allowedTypes
     *
     * @return list<string>
     */
    public static function violations(array $files, SuiteCatalogue $catalogue, array $allowedTypes): array
    {
        $listed = \array_merge(...\array_map(static fn(PropertySuite $suite): array => $suite->files, $catalogue->properties));

        return [
            ...self::each('advanced test file in no suite', \array_diff($files, $listed)),
            ...self::each('suite lists a file that is not an advanced test', \array_diff($listed, $files)),
            ...self::each('suite of a type that is not allowed', self::suitesOfOtherTypes($catalogue, $allowedTypes)),
        ];
    }

    /**
     * @param list<string> $allowedTypes
     *
     * @return list<string>
     */
    private static function suitesOfOtherTypes(SuiteCatalogue $catalogue, array $allowedTypes): array
    {
        $violations = [];
        foreach ([...$catalogue->properties, ...$catalogue->mutations] as $suite) {
            if (! \in_array($suite->type, $allowedTypes, true)) {
                $violations[] = "{$suite->id} ({$suite->type})";
            }
        }

        return $violations;
    }

    /**
     * @param array<string> $subjects
     *
     * @return list<string>
     */
    private static function each(string $problem, array $subjects): array
    {
        return \array_values(\array_map(static fn(string $subject): string => "{$problem}: {$subject}", $subjects));
    }
}
