<?php

declare(strict_types=1);

namespace App\Domain\Exceptions\Infrastructure;

use App\Domain\Exceptions\DomainException;

abstract class AbstractInfrastructureException extends DomainException {}
