<?php

declare(strict_types=1);

namespace App\Domain\RuleFixture\Exceptions;

use App\Domain\Exceptions\AbstractDomainException;
use LogicException;
use RuntimeException;

final class BusinessRuleBroken extends AbstractDomainException {}

final class MisconfiguredDeployment extends LogicException {}

final class BypassesHierarchy extends RuntimeException {}
