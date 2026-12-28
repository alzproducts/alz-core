<?php

declare(strict_types=1);

namespace Tests\Advanced\ContactForms;

use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;

final class FaultSwitch
{
    private Fault $current = Fault::None;

    public function set(Fault $fault): void
    {
        $this->current = $fault;
    }

    public function dieAt(Fault $fault): void
    {
        if ($this->current === $fault) {
            throw new WorkerDiedError($fault->name);
        }
    }

    public function loseHelpScoutAt(Fault $fault): void
    {
        if ($this->current === $fault) {
            throw new ExternalServiceUnavailableException('HelpScout');
        }
    }
}
