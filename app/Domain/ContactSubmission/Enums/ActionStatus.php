<?php

declare(strict_types=1);

namespace App\Domain\ContactSubmission\Enums;

enum ActionStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Completed = 'completed';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Processing => 'Processing',
            self::Completed => 'Completed',
            self::Failed => 'Failed',
        };
    }

    public function isTerminal(): bool
    {
        return match ($this) {
            self::Completed, self::Failed => true,
            self::Pending, self::Processing => false,
        };
    }

    public function summaryPrecedence(): int
    {
        return match ($this) {
            self::Completed => 1,
            self::Failed => 2,
            self::Processing => 3,
            self::Pending => 4,
        };
    }
}
