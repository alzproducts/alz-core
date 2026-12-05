<?php

declare(strict_types=1);

namespace App\Application\ClickUp\Queries;

final readonly class ClickUpTaskQueryParams
{
    /**
     * @param list<string> $statuses
     * @param list<string> $tags
     */
    public function __construct(
        public array $statuses = [],
        public array $tags = [],
    ) {}
}
