<?php

declare(strict_types=1);

namespace App\Presentation\Console\Commands\RuleFixture;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Bus;
use stdClass;

final class DispatchesWithDryRunCommand extends Command
{
    protected $signature = 'fixture:with-dry-run {--dry-run : List what would be dispatched}';

    public function handle(): int
    {
        Bus::dispatch(new stdClass());

        return self::SUCCESS;
    }
}

final class DispatchesWithoutDryRunCommand extends Command // error
{
    protected $signature = 'fixture:without-dry-run';

    public function handle(): int
    {
        Bus::dispatch(new stdClass());

        return self::SUCCESS;
    }
}

final class ReadsOnlyCommand extends Command
{
    protected $signature = 'fixture:reads-only';

    public function handle(): int
    {
        $this->info('Nothing dispatched');

        return self::SUCCESS;
    }
}
