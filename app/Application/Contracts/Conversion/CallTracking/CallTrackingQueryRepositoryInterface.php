<?php

declare(strict_types=1);

namespace App\Application\Contracts\Conversion\CallTracking;

use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;

interface CallTrackingQueryRepositoryInterface
{
    /**
     * @return list<array{call_id: string, visit_ids: list<string>, tracking_number: string}>
     *
     * @throws DatabaseExceptionInterface
     */
    public function findAttributionCollisions(): array;
}
