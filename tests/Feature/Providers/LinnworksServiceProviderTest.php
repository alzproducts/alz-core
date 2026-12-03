<?php

declare(strict_types=1);

namespace Tests\Feature\Providers;

use App\Application\Contracts\Linnworks\OrderRelationRepositoryInterface;
use App\Infrastructure\Linnworks\Repositories\EloquentOrderRelationRepository;
use App\Providers\LinnworksServiceProvider;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
final class LinnworksServiceProviderTest extends TestCase
{
    #[Test]
    public function the_deferred_provider_resolves_the_order_relation_repository(): void
    {
        $this->assertContains(OrderRelationRepositoryInterface::class, new LinnworksServiceProvider($this->app)->provides());
        $this->assertInstanceOf(EloquentOrderRelationRepository::class, $this->app->make(OrderRelationRepositoryInterface::class));
    }
}
