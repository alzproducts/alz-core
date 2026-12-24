<?php

declare(strict_types=1);

namespace Tests\Feature\Providers;

use App\Application\Contracts\Linnworks\ChannelSkuLinkRepositoryInterface;
use App\Application\Contracts\Linnworks\CompositeDefinitionRepositoryInterface;
use App\Application\Contracts\Linnworks\OrderRefundHeaderRepositoryInterface;
use App\Application\Contracts\Linnworks\OrderRefundRepositoryInterface;
use App\Application\Contracts\Linnworks\OrderRelationRepositoryInterface;
use App\Application\Contracts\Linnworks\OrderReturnRepositoryInterface;
use App\Infrastructure\Linnworks\Repositories\EloquentChannelSkuLinkRepository;
use App\Infrastructure\Linnworks\Repositories\EloquentCompositeDefinitionRepository;
use App\Infrastructure\Linnworks\Repositories\EloquentOrderRefundHeaderRepository;
use App\Infrastructure\Linnworks\Repositories\EloquentOrderRefundRepository;
use App\Infrastructure\Linnworks\Repositories\EloquentOrderRelationRepository;
use App\Infrastructure\Linnworks\Repositories\EloquentOrderReturnRepository;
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

    #[Test]
    public function the_deferred_provider_resolves_the_composite_definition_repository(): void
    {
        $this->assertContains(CompositeDefinitionRepositoryInterface::class, new LinnworksServiceProvider($this->app)->provides());
        $this->assertInstanceOf(EloquentCompositeDefinitionRepository::class, $this->app->make(CompositeDefinitionRepositoryInterface::class));
    }

    #[Test]
    public function the_deferred_provider_resolves_the_channel_sku_link_repository(): void
    {
        $this->assertContains(ChannelSkuLinkRepositoryInterface::class, new LinnworksServiceProvider($this->app)->provides());
        $this->assertInstanceOf(EloquentChannelSkuLinkRepository::class, $this->app->make(ChannelSkuLinkRepositoryInterface::class));
    }

    #[Test]
    public function the_deferred_provider_resolves_the_refund_header_refund_and_return_repositories(): void
    {
        $provides = new LinnworksServiceProvider($this->app)->provides();

        $this->assertContains(OrderRefundRepositoryInterface::class, $provides);
        $this->assertContains(OrderRefundHeaderRepositoryInterface::class, $provides);
        $this->assertContains(OrderReturnRepositoryInterface::class, $provides);
        $this->assertInstanceOf(EloquentOrderRefundRepository::class, $this->app->make(OrderRefundRepositoryInterface::class));
        $this->assertInstanceOf(EloquentOrderRefundHeaderRepository::class, $this->app->make(OrderRefundHeaderRepositoryInterface::class));
        $this->assertInstanceOf(EloquentOrderReturnRepository::class, $this->app->make(OrderReturnRepositoryInterface::class));
    }
}
