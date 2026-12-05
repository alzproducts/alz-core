<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Contracts\ReviewsIo\ChangedRatingQueryRepositoryInterface;
use App\Application\Contracts\ReviewsIo\ProductRatingRepositoryInterface;
use App\Application\Contracts\ReviewsIoClientInterface;
use App\Infrastructure\ReviewsIo\Repositories\ChangedRatingQueryRepository;
use App\Infrastructure\ReviewsIo\Repositories\EloquentProductRatingRepository;
use App\Infrastructure\ReviewsIo\ReviewsIoClientFactory;
use App\Infrastructure\Support\TransientLogThrottle;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Support\DeferrableProvider;
use Illuminate\Support\ServiceProvider;
use Override;

final class ReviewsIoServiceProvider extends ServiceProvider implements DeferrableProvider
{
    #[Override]
    public function register(): void
    {
        $this->app->singleton(
            ReviewsIoClientInterface::class,
            static fn(Application $app): ReviewsIoClientInterface => ReviewsIoClientFactory::create($app->make(TransientLogThrottle::class)),
        );

        $this->app->scoped(
            ProductRatingRepositoryInterface::class,
            EloquentProductRatingRepository::class,
        );

        $this->app->scoped(
            ChangedRatingQueryRepositoryInterface::class,
            ChangedRatingQueryRepository::class,
        );
    }

    /**
     * @return list<class-string>
     */
    #[Override]
    public function provides(): array
    {
        return [
            ChangedRatingQueryRepositoryInterface::class,
            ProductRatingRepositoryInterface::class,
            ReviewsIoClientInterface::class,
        ];
    }
}
