<?php

declare(strict_types=1);

namespace App\Domain\Exceptions\Contracts;

use Throwable;

interface ContextualExceptionInterface extends Throwable
{
    /**
     * @return array<string, mixed>
     */
    public function context(): array;
}
