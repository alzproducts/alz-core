<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\Api\Controllers;

use App\Presentation\Http\Api\Controllers\ProductPricingUpdateController;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\AuthenticatesAsApprovedUser;
use Tests\TestCase;

#[CoversClass(ProductPricingUpdateController::class)]
final class ProductPricingUpdateControllerTest extends TestCase
{
    use AuthenticatesAsApprovedUser;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        \config([
            'shopwired.api_key' => 'verify-placeholder',
            'shopwired.api_secret' => 'verify-placeholder',
        ]);
    }

    #[Test]
    public function rejects_a_price_update_with_an_invalid_sku(): void
    {
        $this->asApprovedUser()
            ->putJson('/api/products/1/prices', [
                'sku_updates' => [['sku' => \str_repeat('A', 65), 'price' => 12.0]],
            ])
            ->assertUnprocessable()
            ->assertJsonPath('error.type', 'validation_error')
            ->assertJsonPath('error.message', 'Invalid SKU');
    }
}
