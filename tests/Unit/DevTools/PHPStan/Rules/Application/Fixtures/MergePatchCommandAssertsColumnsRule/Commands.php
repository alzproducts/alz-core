<?php

declare(strict_types=1);

namespace App\Application\RuleFixture\Commands;

final readonly class AssertingCommand
{
    /**
     * @param array<string, mixed> $valuesToSet
     * @param list<string> $columnsToClear
     */
    public function __construct(
        public array $valuesToSet,
        public array $columnsToClear,
    ) {
        self::assertMergePatchColumns($valuesToSet, $columnsToClear);
    }

    /**
     * @param array<string, mixed> $valuesToSet
     * @param list<string> $columnsToClear
     */
    private static function assertMergePatchColumns(array $valuesToSet, array $columnsToClear): void {}
}

final readonly class UncheckedCommand // error
{
    /**
     * @param array<string, mixed> $valuesToSet
     * @param list<string> $columnsToClear
     */
    public function __construct(
        public array $valuesToSet,
        public array $columnsToClear,
    ) {}
}

final readonly class NotMergePatchCommand
{
    /**
     * @param array<string, mixed> $valuesToSet
     */
    public function __construct(
        public array $valuesToSet,
    ) {}
}
