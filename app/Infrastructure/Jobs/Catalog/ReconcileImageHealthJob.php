<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Catalog;

use App\Application\Catalog\UseCases\AuditImageHealthUseCase;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use App\Infrastructure\Jobs\Middleware\FailOnPermanentFailures;
use Illuminate\Contracts\Queue\ShouldBeUnique;

final class ReconcileImageHealthJob extends AbstractJob implements ShouldBeUnique
{
    public int $timeout = 120;

    public int $uniqueFor = 3600;

    public function uniqueId(): string
    {
        return 'reconcile-image-health';
    }

    public function __construct()
    {
        parent::__construct();
        $this->onQueue(QueueName::Low->value);
    }

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::Frequent;
    }

    /** @return list<Vendor> */
    public function vendors(): array
    {
        return [];
    }

    /**
     * @throws DatabaseExceptionInterface
     */
    public function handle(AuditImageHealthUseCase $useCase): void
    {
        $useCase->execute();
    }

    /** @return list<object> */
    protected function outerMiddleware(): array
    {
        return [
            new FailOnPermanentFailures(),
        ];
    }
}
