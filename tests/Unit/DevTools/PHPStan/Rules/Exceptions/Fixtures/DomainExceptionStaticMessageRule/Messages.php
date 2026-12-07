<?php

declare(strict_types=1);

namespace App\Domain\RuleFixture\Exceptions;

use App\Domain\Exceptions\AbstractDomainException;
use InvalidArgumentException;

abstract class ForwardingBase extends AbstractDomainException
{
    public function __construct(string $message)
    {
        parent::__construct($message);
    }
}

final class StaticMessage extends AbstractDomainException
{
    public function __construct()
    {
        parent::__construct('Order could not be stored');
    }
}

final class LiteralChoice extends AbstractDomainException
{
    public function __construct(bool $retryable)
    {
        parent::__construct($retryable ? 'Order store timed out' : 'Order store refused');
    }
}

final class ForwardedLiteral extends ForwardingBase
{
    public function __construct()
    {
        parent::__construct('Forwarded literal');
    }
}

final class InterpolatedMessage extends AbstractDomainException
{
    public function __construct(string $orderId)
    {
        parent::__construct("Order {$orderId} could not be stored"); // error
    }
}

final class SummaryWithDetail extends AbstractDomainException
{
    private const string SUMMARY = 'API response validation failed';

    public function __construct(?string $detail)
    {
        parent::__construct($detail === null ? self::SUMMARY : self::SUMMARY . ": {$detail}"); // error
    }
}

final class ParameterMessage extends AbstractDomainException
{
    public function __construct(string $reason)
    {
        parent::__construct($reason); // error
    }
}

final class NamedForwardedMessage extends ForwardingBase
{
    public function __construct(int $count)
    {
        parent::__construct(message: 'Rows: ' . $count); // error
    }
}

final class Thrower
{
    public function invalid(string $value): never
    {
        throw new InvalidArgumentException("Invalid value: {$value}"); // error
    }

    public function fixed(): never
    {
        throw new InvalidArgumentException('Invalid value');
    }
}
