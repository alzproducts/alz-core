<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\Api\Controllers;

use App\Infrastructure\Shopwired\Models\BrandModel;
use App\Presentation\Http\Api\Responses\QueryStringPaginatorFactory;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\SendsRoleTokens;
use Tests\TestCase;

#[CoversClass(QueryStringPaginatorFactory::class)]
final class BrandControllerPaginationTest extends TestCase
{
    use DatabaseTransactions;
    use SendsRoleTokens;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeSupabaseJwks();
    }

    #[Test]
    public function the_next_link_points_at_the_brands_route(): void
    {
        $this->brand(2_144_000_001);
        $this->brand(2_144_000_002);

        $next = $this->asRole('standard')->getJson('/api/brands?per_page=1')->assertOk()->json('links.next');

        self::assertIsString($next);
        self::assertSame('/api/brands', \parse_url($next, \PHP_URL_PATH));
        self::assertSame('per_page=1&page=2', \parse_url($next, \PHP_URL_QUERY));
    }

    private function brand(int $externalId): void
    {
        BrandModel::query()->create([
            'external_id' => $externalId,
            'shopwired_created_at' => '2026-11-01 10:00:00+00',
            'title' => 'Brand ' . $externalId,
            'slug' => 'brand-' . $externalId,
            'url' => 'https://example.com/brand-' . $externalId,
            'active' => true,
            'featured' => false,
            'sort_order' => 0,
            'custom_fields' => [],
        ]);
    }
}
