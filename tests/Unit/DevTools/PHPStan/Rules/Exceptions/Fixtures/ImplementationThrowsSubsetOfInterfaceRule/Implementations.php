<?php

declare(strict_types=1);

namespace App\RuleFixture\ThrowsSubset;

use RuntimeException;

class StoreFailed extends RuntimeException {}

final class StoreTimedOut extends StoreFailed {}

final class StoreRefused extends RuntimeException {}

interface OrderStore
{
    /**
     * @throws StoreFailed
     */
    public function save(string $orderId): void;

    public function count(): int;
}

final class ConformingStore implements OrderStore
{
    /**
     * @throws StoreTimedOut
     */
    public function save(string $orderId): void
    {
        throw new StoreTimedOut('Store timed out');
    }

    public function count(): int
    {
        return 0;
    }
}

final class WideningStore implements OrderStore
{
    /**
     * @throws StoreFailed
     * @throws StoreRefused
     */
    public function save(string $orderId): void // error
    {
        throw new StoreRefused('Store refused');
    }

    /**
     * @throws StoreRefused
     */
    public function count(): int // error
    {
        throw new StoreRefused('Store refused');
    }
}
