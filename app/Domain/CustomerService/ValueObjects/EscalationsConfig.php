<?php

declare(strict_types=1);

namespace App\Domain\CustomerService\ValueObjects;

use InvalidArgumentException;
use Webmozart\Assert\Assert;

final readonly class EscalationsConfig
{
    /**
     * @param array<int, string> $priorityTags
     * @param array<int, string> $excludedTags
     *
     * @throws InvalidArgumentException
     */
    public function __construct(
        public int $lateThresholdHours,
        public int $latePriorityThresholdHours,
        public array $priorityTags,
        public array $excludedTags,
        public string $assignedTag,
    ) {
        Assert::greaterThan($lateThresholdHours, 0, 'Late threshold must be positive hours');
        Assert::greaterThan($latePriorityThresholdHours, 0, 'Late priority threshold must be positive hours');
        Assert::lessThanEq(
            $latePriorityThresholdHours,
            $lateThresholdHours,
            'Priority threshold should be <= standard threshold',
        );
        Assert::notEmpty($assignedTag, 'Assigned tag cannot be empty');
    }

    public function isPriorityTag(string $tag): bool
    {
        return \in_array($tag, $this->priorityTags, true);
    }

    public function isExcludedTag(string $tag): bool
    {
        return \in_array($tag, $this->excludedTags, true);
    }

    public function isAssignedTag(string $tag): bool
    {
        return $tag === $this->assignedTag;
    }
}
