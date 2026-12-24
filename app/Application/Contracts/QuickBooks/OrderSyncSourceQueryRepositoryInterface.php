<?php

declare(strict_types=1);

namespace App\Application\Contracts\QuickBooks;

use App\Application\QuickBooks\OrderSync\DTOs\CatchUpCandidateWindowDTO;
use App\Application\QuickBooks\OrderSync\DTOs\SourceOrderRowDTO;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use DateTimeImmutable;

interface OrderSyncSourceQueryRepositoryInterface
{
    /**
     * @param list<int> $references
     *
     * @return array<int, SourceOrderRowDTO>
     *
     * @throws DatabaseExceptionInterface
     */
    public function findByReferences(array $references): array;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function countPlacedIn(DateTimeImmutable $from, DateTimeImmutable $before): int;

    /**
     * @return list<int>
     *
     * @throws DatabaseExceptionInterface
     */
    public function referencesPlacedIn(DateTimeImmutable $from, DateTimeImmutable $before): array;

    /**
     * @return list<int>
     *
     * @throws DatabaseExceptionInterface
     */
    public function catchUpCandidates(CatchUpCandidateWindowDTO $window): array;
}
