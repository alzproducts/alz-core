<?php

declare(strict_types=1);

namespace App\Infrastructure\Marketing\Queries;

use App\Domain\ContactSubmission\Enums\ContactSubmissionView;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final readonly class ContactSubmissionDashboardQuery
{
    private const int COMPLETED_VIEW_MONTHS = 4;

    /**
     * @param Builder<covariant Model> $q
     */
    public static function applyView(Builder $q, ContactSubmissionView $view): void
    {
        $q->where('has_ad_id', true)
            ->where('stage', $view->value)
            ->orderBy('created_at', $view === ContactSubmissionView::Triage ? 'asc' : 'desc');

        if ($view === ContactSubmissionView::Completed) {
            $q->where('created_at', '>=', CarbonImmutable::now()->startOfMonth()->subMonths(self::COMPLETED_VIEW_MONTHS));
        }
    }
}
