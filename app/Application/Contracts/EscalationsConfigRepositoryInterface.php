<?php

/** @noinspection PhpClassNamingConventionInspection */

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Domain\CustomerService\ValueObjects\EscalationsConfig;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\Data\MalformedStoredDataException;
use App\Domain\Exceptions\Infrastructure\ConfigurationNotFoundException;

interface EscalationsConfigRepositoryInterface
{
    /**
     * @throws ConfigurationNotFoundException
     * @throws DatabaseExceptionInterface
     * @throws MalformedStoredDataException
     */
    public function get(): EscalationsConfig;
}
