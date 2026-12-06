<?php

declare(strict_types=1);

namespace App\Application\HelpScout\Config;

use App\Domain\ValueObjects\IntId;

final readonly class HelpScoutSystemUserId
{
    public function __construct(
        public IntId $value,
    ) {}
}
