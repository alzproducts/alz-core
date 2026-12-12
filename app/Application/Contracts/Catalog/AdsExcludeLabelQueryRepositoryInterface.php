<?php

declare(strict_types=1);

namespace App\Application\Contracts\Catalog;

use App\Application\Catalog\AdsExclude\AdsExcludeLabelChangeDTO;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use DateTimeImmutable;

interface AdsExcludeLabelQueryRepositoryInterface
{
    /**
     * Active products whose custom_label_3 differs from what the Ads Exclude rule and its overrides decide, over the
     * London days before $today, which the caller pins to the first of a month.
     *
     * @return list<AdsExcludeLabelChangeDTO>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function findChanges(DateTimeImmutable $today): array;
}
