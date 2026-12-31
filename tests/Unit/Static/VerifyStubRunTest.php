<?php

declare(strict_types=1);

namespace Tests\Unit\Static;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Process\Process;
use Tests\TestCase;
use Tests\Unit\Static\Support\VerifyStubRun;

#[CoversNothing]
#[Group('repo-static')]
final class VerifyStubRunTest extends TestCase
{
    #[Test]
    public function stubbed_scripts_shorten_only_sleeps_of_two_seconds_or_less(): void
    {
        $run = new VerifyStubRun();

        try {
            // intentional: the fastest of three, so one stall on a loaded machine cannot fail the test.
            $this->assertLessThan(0.5, \min(self::seconds($run, '2'), self::seconds($run, '2'), self::seconds($run, '2')));
            $this->assertGreaterThanOrEqual(2.1, self::seconds($run, '2.1'));
        } finally {
            $run->remove();
        }
    }

    private static function seconds(VerifyStubRun $run, string $sleep): float
    {
        $started = \microtime(true);
        (new Process(['/bin/sh', '-c', 'sleep "$1"', 'sh', $sleep], null, ['PATH' => "{$run->root}/bin:" . \getenv('PATH')]))->mustRun();

        return \microtime(true) - $started;
    }
}
