<?php

declare(strict_types=1);

namespace App\Domain\ContactSubmission\Enums;

/**
 * Processing status for a contact submission action.
 *
 * These values match the CHECK constraint in customer_service.contact_submission_actions.
 *
 * There is deliberately no `retrying` case: an action waiting out a retry is `pending` with
 * `next_attempt_at`, and `processing` means only that a worker holds a claim. A new value would show
 * as NULL in the dashboard views' status CASE blocks, which have no ELSE, until the views, the CHECK
 * constraint, the partial indexes and the frontend all change.
 */
enum ActionStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Completed = 'completed';
    case Failed = 'failed';

    /**
     * Human-readable label for display.
     */
    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Processing => 'Processing',
            self::Completed => 'Completed',
            self::Failed => 'Failed',
        };
    }

    /**
     * Determines if this status represents a terminal state.
     */
    public function isTerminal(): bool
    {
        return match ($this) {
            self::Completed, self::Failed => true,
            self::Pending, self::Processing => false,
        };
    }
}
