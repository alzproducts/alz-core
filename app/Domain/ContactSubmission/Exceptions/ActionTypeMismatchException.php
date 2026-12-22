<?php

declare(strict_types=1);

namespace App\Domain\ContactSubmission\Exceptions;

use App\Domain\ContactSubmission\Enums\ActionType;
use LogicException;

final class ActionTypeMismatchException extends LogicException
{
    public function __construct(
        public readonly string $actionId,
        public readonly ActionType $expected,
        public readonly ActionType $actual,
    ) {
        parent::__construct('Action type does not match the processing pipeline');
    }

    /**
     * @return array{action_id: string, expected: string, actual: string}
     */
    public function context(): array
    {
        return [
            'action_id' => $this->actionId,
            'expected' => $this->expected->value,
            'actual' => $this->actual->value,
        ];
    }
}
