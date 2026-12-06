<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Filters;

use App\Infrastructure\Jobs\Shopwired\SyncShopwiredFilterGroupsJob;
use Illuminate\Support\Facades\Log;

final class UnknownFilterGroupReporter
{
    /** @var array<int, int> */
    private array $countsByOptionNo = [];

    private bool $registered = false;

    public function record(int $optionNo): void
    {
        $this->countsByOptionNo[$optionNo] = ($this->countsByOptionNo[$optionNo] ?? 0) + 1;

        $this->registerFlushOnce();
    }

    private function registerFlushOnce(): void
    {
        if ($this->registered) {
            return;
        }

        $this->registered = true;
        \app()->terminating(function (): void {
            $this->flush();
        });
    }

    private function flush(): void
    {
        if ($this->countsByOptionNo === []) {
            return;
        }

        Log::warning('Unknown filter group optionNos encountered - definitions out of sync with ShopWired', [
            'resync_job' => SyncShopwiredFilterGroupsJob::class,
            'by_option_no' => $this->countsByOptionNo,
        ]);
    }
}
