<?php

declare(strict_types=1);

namespace Tests\Advanced\Runner;

use Webmozart\Assert\Assert;

/**
 * A make target that ends in one Pest mutation run, after the mutation canary.
 */
final readonly class MutationSuite
{
    public const string ENGINE = 'pest-mutate';

    public function __construct(
        public string $id,
        public string $type,
        public string $makeTarget,
    ) {
        Assert::stringNotEmpty($id, 'A suite needs an id');
        Assert::stringNotEmpty($type, 'A suite needs a type');
        Assert::stringNotEmpty($makeTarget, 'A mutation suite needs a make target');
    }
}
