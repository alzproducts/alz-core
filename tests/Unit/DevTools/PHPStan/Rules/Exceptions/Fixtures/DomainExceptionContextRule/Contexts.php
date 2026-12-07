<?php

declare(strict_types=1);

namespace App\Domain\RuleFixture\Exceptions;

use App\Domain\Exceptions\AbstractDomainException;
use Override;

final class NoProperties extends AbstractDomainException
{
    public function __construct()
    {
        parent::__construct('Nothing to add');
    }
}

final class ReturnsContext extends AbstractDomainException
{
    public function __construct(public readonly string $orderId)
    {
        parent::__construct('Order failed');
    }

    #[Override]
    public function context(): array
    {
        return ['order_id' => $this->orderId];
    }
}

final class HidesContext extends AbstractDomainException // error
{
    public function __construct(public readonly string $orderId)
    {
        parent::__construct('Order failed');
    }
}
