<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\Api\Controllers;

use App\Application\Inventory\UseCases\GenerateVariantSkusUseCase;
use App\Domain\Exceptions\InvalidConfigurationException;
use App\Infrastructure\Linnworks\LinnworksClientFactory;
use App\Infrastructure\Shopwired\ShopwiredClientFactory;
use App\Presentation\Http\Api\Controllers\ProductPricingUpdateController;
use App\Presentation\Http\Api\Controllers\ProductUpdateController;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
final class ProductControllersBlankLinnworksTest extends TestCase
{
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        LinnworksClientFactory::reset();
        ShopwiredClientFactory::reset();
        \config([
            'shopwired.api_key' => 'verify-placeholder',
            'shopwired.api_secret' => 'verify-placeholder',
            'linnworks.application_id' => '',
            'linnworks.application_secret' => '',
            'linnworks.installation_token' => '',
        ]);
    }

    #[Override]
    protected function tearDown(): void
    {
        LinnworksClientFactory::reset();
        ShopwiredClientFactory::reset();

        parent::tearDown();
    }

    #[Test]
    public function product_update_controller_builds_with_blank_linnworks_config(): void
    {
        $this->assertInstanceOf(ProductUpdateController::class, $this->app->make(ProductUpdateController::class));
    }

    #[Test]
    public function product_pricing_update_controller_builds_with_blank_linnworks_config(): void
    {
        $this->assertInstanceOf(ProductPricingUpdateController::class, $this->app->make(ProductPricingUpdateController::class));
    }

    #[Test]
    public function the_linnworks_only_use_case_still_fails_on_blank_config(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->app->make(GenerateVariantSkusUseCase::class);
    }
}
