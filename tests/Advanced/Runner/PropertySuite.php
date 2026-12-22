<?php

declare(strict_types=1);

namespace Tests\Advanced\Runner;

use Webmozart\Assert\Assert;

/**
 * Property tests written with Eris.
 */
final readonly class PropertySuite
{
    public const string ENGINE = 'eris';

    /**
     * @param non-empty-list<string> $files repo-relative test files
     */
    public function __construct(
        public string $id,
        public string $type,
        public int $cases,
        public array $files,
    ) {
        Assert::stringNotEmpty($id, 'A suite needs an id');
        Assert::stringNotEmpty($type, 'A suite needs a type');
        Assert::greaterThan($cases, 0, 'A property suite needs a case count above zero');
    }
}
