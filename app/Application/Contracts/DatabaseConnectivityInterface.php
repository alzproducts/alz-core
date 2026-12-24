<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;

interface DatabaseConnectivityInterface
{
    /**
     * @throws DatabaseExceptionInterface
     */
    public function verifyConnectivity(?string $connection = null): void;
}
