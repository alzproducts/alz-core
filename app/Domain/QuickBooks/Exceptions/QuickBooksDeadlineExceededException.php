<?php

declare(strict_types=1);

namespace App\Domain\QuickBooks\Exceptions;

use App\Domain\Exceptions\AbstractDomainException;
use Override;
use Throwable;

final class QuickBooksDeadlineExceededException extends AbstractDomainException
{
    public function __construct(
        public readonly float $secondsLeft,
        ?Throwable $previous = null,
    ) {
        parent::__construct('QuickBooks call could not start before its deadline', 0, $previous);
    }

    #[Override]
    public function context(): array
    {
        return ['seconds_left' => $this->secondsLeft];
    }
}
