<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\ContactSubmission\Resolvers\ExistingConversationResolver;
use App\Application\Contracts\ContactSubmission\ContactFormDispatcherInterface;
use App\Application\Contracts\ContactSubmission\ContactSubmissionActionRepositoryInterface;
use App\Application\Contracts\ContactSubmission\ContactSubmissionDashboardQueryRepositoryInterface;
use App\Application\Contracts\ContactSubmission\ContactSubmissionRepositoryInterface;
use App\Application\Contracts\Conversion\PotentialConversion\PotentialConversionAnnotationRepositoryInterface;
use App\Application\Contracts\EmailValidationServiceInterface;
use App\Application\Contracts\HelpScout\ContactConversationLookupInterface;
use App\Application\Contracts\HelpScout\ConversationWriteClientInterface;
use App\Infrastructure\HelpScout\Dispatchers\QueuedContactFormDispatcher;
use App\Infrastructure\HelpScout\HelpScoutClientFactory;
use App\Infrastructure\HelpScout\StandIns\StandInConversationWriteClient;
use App\Infrastructure\Ingest\ContactSubmission\Repositories\EloquentContactSubmissionActionRepository;
use App\Infrastructure\Ingest\ContactSubmission\Repositories\EloquentContactSubmissionRepository;
use App\Infrastructure\Integrations\IntegrationCredentials;
use App\Infrastructure\Marketing\Repositories\EloquentContactSubmissionDashboardQueryRepository;
use App\Infrastructure\Marketing\Repositories\EloquentPotentialConversionAnnotationRepository;
use App\Infrastructure\Validation\EmailValidationService;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Support\DeferrableProvider;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\ServiceProvider;
use Override;
use Psr\Log\LoggerInterface;

final class ContactSubmissionServiceProvider extends ServiceProvider implements DeferrableProvider
{
    #[Override]
    public function register(): void
    {
        $this->registerDispatchers();
        $this->registerRepositories();
        $this->registerServices();
    }

    private function registerDispatchers(): void
    {
        $this->app->singleton(ContactFormDispatcherInterface::class, QueuedContactFormDispatcher::class);
    }

    private function registerRepositories(): void
    {
        $this->registerWriteRepositories();
        $this->registerDashboardRepositories();
    }

    private function registerWriteRepositories(): void
    {
        $this->app->singleton(
            ContactSubmissionRepositoryInterface::class,
            EloquentContactSubmissionRepository::class,
        );

        $this->app->singleton(
            ContactSubmissionActionRepositoryInterface::class,
            EloquentContactSubmissionActionRepository::class,
        );
    }

    private function registerDashboardRepositories(): void
    {
        $this->app->singleton(
            ContactSubmissionDashboardQueryRepositoryInterface::class,
            EloquentContactSubmissionDashboardQueryRepository::class,
        );

        $this->app->singleton(
            PotentialConversionAnnotationRepositoryInterface::class,
            EloquentPotentialConversionAnnotationRepository::class,
        );

        $this->app->when(EloquentPotentialConversionAnnotationRepository::class)
            ->needs('$attributionWindowHours')
            ->give(static fn(): int => Config::integer('call-tracking.attribution_window_hours'));
    }

    private function registerServices(): void
    {
        $this->app->singleton(
            ConversationWriteClientInterface::class,
            static fn(Application $app): ConversationWriteClientInterface => IntegrationCredentials::areSet(IntegrationCredentials::HELPSCOUT)
                ? $app->make(HelpScoutClientFactory::class)->createConversationWriteClient()
                : $app->make(StandInConversationWriteClient::class),
        );

        $this->app->singleton(
            EmailValidationServiceInterface::class,
            EmailValidationService::class,
        );

        $this->registerResolvers();
    }

    private function registerResolvers(): void
    {
        $this->app->bind(
            ExistingConversationResolver::class,
            static fn(Application $app): ExistingConversationResolver => new ExistingConversationResolver(
                $app->make(ContactConversationLookupInterface::class),
                $app->make(ContactSubmissionActionRepositoryInterface::class),
                $app->make(LoggerInterface::class),
                Config::integer('helpscout.mailboxes.support'),
            ),
        );
    }

    /**
     * @return list<class-string>
     */
    #[Override]
    public function provides(): array
    {
        return [
            ContactFormDispatcherInterface::class,
            ContactSubmissionRepositoryInterface::class,
            ContactSubmissionActionRepositoryInterface::class,
            ContactSubmissionDashboardQueryRepositoryInterface::class,
            PotentialConversionAnnotationRepositoryInterface::class,
            ConversationWriteClientInterface::class,
            EmailValidationServiceInterface::class,
            ExistingConversationResolver::class,
        ];
    }
}
