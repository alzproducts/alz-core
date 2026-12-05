<?php

declare(strict_types=1);

namespace App\Application\Contracts\Access;

interface ConnectionPeerResolverInterface
{
    public function resolve(?string $reportedAddress): ?string;
}
