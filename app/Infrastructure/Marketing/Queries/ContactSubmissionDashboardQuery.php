<?php

declare(strict_types=1);

namespace App\Infrastructure\Marketing\Queries;

use App\Domain\ContactSubmission\Enums\ActionStatus;
use App\Domain\ContactSubmission\Enums\ContactSubmissionView;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final readonly class ContactSubmissionDashboardQuery
{
    /**
     * @param Builder<covariant Model> $q
     */
    public static function applyView(Builder $q, ContactSubmissionView $view): void
    {
        match ($view) {
            ContactSubmissionView::Triage => self::applyTriage($q),
            ContactSubmissionView::AwaitingQuote => self::applyAwaitingQuote($q),
            ContactSubmissionView::Failed => self::applyFailed($q),
            ContactSubmissionView::Completed => self::applyCompleted($q),
        };
    }

    /**
     * @param Builder<covariant Model> $q
     */
    private static function applyTriage(Builder $q): void
    {
        $q->where('has_ad_id', true)
            ->whereNull('lead_status')
            ->whereNull('dismissed_at')
            ->orderBy('created_at');
    }

    /**
     * @param Builder<covariant Model> $q
     */
    private static function applyAwaitingQuote(Builder $q): void
    {
        $q->where('has_ad_id', true)
            ->where('lead_status', ActionStatus::Completed->value)
            ->whereNull('quote_status')
            ->where('is_potential_quote', true)
            ->whereNull('dismissed_at')
            ->orderByDesc('created_at');
    }

    /**
     * @param Builder<covariant Model> $q
     */
    private static function applyFailed(Builder $q): void
    {
        $q->where('has_ad_id', true)
            ->where(static function (Builder $q): void {
                $q->where('lead_status', ActionStatus::Failed->value)
                    ->orWhere('quote_status', ActionStatus::Failed->value);
            })
            ->orderByDesc('created_at');
    }

    /**
     * @param Builder<covariant Model> $q
     */
    private static function applyCompleted(Builder $q): void
    {
        $cutoff = CarbonImmutable::now()->startOfMonth()->subMonths(4);

        $q->where('has_ad_id', true)
            ->where(static function (Builder $q): void {
                $q->where('quote_status', ActionStatus::Completed->value)
                    ->orWhere(static function (Builder $q): void {
                        $q->where('lead_status', ActionStatus::Completed->value)
                            ->where('is_potential_quote', false);
                    });
            })
            ->where('created_at', '>=', $cutoff)
            ->orderByDesc('created_at');
    }
}
