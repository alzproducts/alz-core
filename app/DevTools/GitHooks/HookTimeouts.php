<?php

declare(strict_types=1);

namespace App\DevTools\GitHooks;

final class HookTimeouts
{
    public const int PEST_SECONDS = 600;

    public const int TLINT_SECONDS = 180;

    public const int DEPTRAC_SECONDS = 120;

    public const int PHPARKITECT_SECONDS = 90;

    public const int PHPSTAN_SECONDS = 600;
}
