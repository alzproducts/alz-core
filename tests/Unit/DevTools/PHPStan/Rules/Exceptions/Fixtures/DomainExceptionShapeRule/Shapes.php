<?php

declare(strict_types=1);

namespace App\Domain\RuleFixture\Exceptions;

use App\Domain\Exceptions\AbstractDomainException;
use LogicException;

abstract class OpenBase extends AbstractDomainException
{
    public function __construct(public readonly string $service)
    {
        parent::__construct('Service failed');
    }
}

final class ClosedWithReadonly extends AbstractDomainException
{
    public readonly int $attempts;

    public function __construct(public readonly string $orderId, int $attempts)
    {
        $this->attempts = $attempts;
        parent::__construct('Order failed');
    }
}

class NotFinal extends LogicException // error
{}

final class MutableProperty extends AbstractDomainException
{
    public int $attempts = 0; // error

    public function __construct(
        public string $orderId, // error
    ) {
        parent::__construct('Order failed');
    }
}
