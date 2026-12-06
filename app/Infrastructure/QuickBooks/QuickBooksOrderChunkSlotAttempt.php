<?php

declare(strict_types=1);

namespace App\Infrastructure\QuickBooks;

use Closure;
use Throwable;

final class QuickBooksOrderChunkSlotAttempt
{
    public private(set) bool $ran = false;

    public private(set) ?Throwable $failure = null;

    /**
     * @param-immediately-invoked-callable $work
     *
     * @param Closure(): void $work
     *
     * @throws Throwable
     */
    public function run(Closure $work): void
    {
        $this->ran = true;

        try {
            $work();
        } catch (Throwable $e) {
            $this->failure = $e;

            throw $e;
        }
    }
}
