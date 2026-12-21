<?php

declare(strict_types=1);

namespace Tests\Support\BypassFinals;

use DG\BypassFinals\PHPUnitExtension;
use PHPUnit\Runner\Extension\Extension;
use PHPUnit\Runner\Extension\Facade;
use PHPUnit\Runner\Extension\ParameterCollection;
use PHPUnit\TextUI\Configuration\Configuration;

/** Bootstraps BypassFinals' own PHPUnit extension, with the same parameters, only when BypassFinalsSwitch is on. */
final class BypassFinalsExtension implements Extension
{
    public function bootstrap(Configuration $configuration, Facade $facade, ParameterCollection $parameters): void
    {
        if (BypassFinalsSwitch::isOn()) {
            new PHPUnitExtension()->bootstrap($configuration, $facade, $parameters);
        }
    }
}
