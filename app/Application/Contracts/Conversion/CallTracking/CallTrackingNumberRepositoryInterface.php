<?php

declare(strict_types=1);

namespace App\Application\Contracts\Conversion\CallTracking;

use App\Domain\Conversion\CallTracking\ValueObjects\PhoneNumberE164;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\Data\InvalidFormatException;

interface CallTrackingNumberRepositoryInterface
{
    /**
     * @return list<PhoneNumberE164>
     *
     * @throws DatabaseExceptionInterface
     * @throws InvalidFormatException
     */
    public function findAllActive(): array;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function incrementAndGetCounterAtomically(): int;
}
