<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\Data\InvalidEnumValueException;
use Psr\Log\LoggerInterface;

/**
 * @template T of object
 */
abstract readonly class AbstractDriftSyncUseCase
{
    public function __construct(
        protected LoggerInterface $logger,
    ) {}

    /**
     * @throws DatabaseExceptionInterface
     * @throws InvalidEnumValueException
     */
    protected function process(): void
    {
        $name = $this->syncName();

        $drift = $this->fetchDrift();

        if ($drift === []) {
            $this->logger->info("{$name}: no drift detected");

            return;
        }

        $counts = $this->dispatchAllAndCount($drift);

        $this->logger->info("{$name}: dispatched drift corrections", $counts);
    }

    /**
     * @param list<T> $drift
     * @return array<string, int>
     *
     * @throws DatabaseExceptionInterface
     * @throws InvalidEnumValueException
     */
    private function dispatchAllAndCount(array $drift): array
    {
        $total = 0;
        $breakdown = [];

        foreach ($drift as $item) {
            $this->dispatchOne($item);
            ++$total;

            $key = $this->countKey($item);

            if ($key !== null) {
                $breakdown[$key] = ($breakdown[$key] ?? 0) + 1;
            }
        }

        return ['count' => $total] + $breakdown;
    }

    /**
     * @return list<T>
     *
     * @throws DatabaseExceptionInterface
     * @throws InvalidEnumValueException
     */
    abstract protected function fetchDrift(): array;

    /**
     * @param T $item
     *
     * @throws DatabaseExceptionInterface
     * @throws InvalidEnumValueException
     */
    abstract protected function dispatchOne(object $item): void;

    abstract protected function syncName(): string;

    /**
     * @param T $item
     */
    protected function countKey(object $item): ?string
    {
        return null;
    }
}
