<?php

declare(strict_types=1);

namespace Tests\Advanced\QuickBooksCustomers;

final readonly class PlannedFault
{
    public const int LOOKUP = 0;

    public const int FIRST_CREATE = 1;

    /**
     * @param int $call which call of the sync it hits, counted from the lookup
     */
    public function __construct(
        private CallFault $fault,
        private int $call,
    ) {}

    public static function none(): self
    {
        return new self(CallFault::None, self::LOOKUP);
    }

    public function at(int $call): CallFault
    {
        return $call === $this->call ? $this->fault : CallFault::None;
    }
}
