<?php

declare(strict_types=1);

namespace Tests\Advanced\Runner;

use RuntimeException;

final class ShrinkingStoppedException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('stopped looking for a smaller failing input after the allowed attempts');
    }
}
