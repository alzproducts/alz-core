<?php

declare(strict_types=1);

namespace Tests\Support\BypassFinals;

/**
 * BypassFinals runs only when BYPASS_FINALS=1: enable() turns opcache off for the rest of the process, so every
 * worker that has it on keeps each file it includes in memory. Test classes that mock a final class carry
 * #[Group(BypassFinalsSwitch::GROUP)] and run in their own Pest invocation with the variable set.
 */
final class BypassFinalsSwitch
{
    public const string VARIABLE = 'BYPASS_FINALS';

    public const string GROUP = 'bypass-finals';

    public static function isOn(): bool
    {
        return \getenv(self::VARIABLE) === '1';
    }
}
