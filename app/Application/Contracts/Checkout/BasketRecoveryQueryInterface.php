<?php

declare(strict_types=1);

namespace App\Application\Contracts\Checkout;

use App\Application\Checkout\DTOs\BasketRecoveryMatchDTO;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\Data\MalformedStoredDataException;

interface BasketRecoveryQueryInterface
{
    /**
     * @return list<BasketRecoveryMatchDTO>
     *
     * @throws DatabaseExceptionInterface
     * @throws MalformedStoredDataException
     */
    public function getMatches(int $scopeWindowDays, bool $onlyNeedsUpdate): array;
}
