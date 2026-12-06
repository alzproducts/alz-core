<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\Api\Controllers;

use App\Application\Catalog\Queries\VariationListQueryParams;
use App\Application\Contracts\Catalog\VariationQueryRepositoryInterface;
use App\Domain\Catalog\Product\Enums\PopularityBucket;
use App\Domain\Catalog\Product\Enums\VariationFilterField;
use App\Domain\Catalog\Product\Enums\VariationSortField;
use App\Domain\Shared\Pagination\Enums\SortDirection;
use App\Domain\ValueObjects\PaginatedList;
use App\Presentation\Http\Api\Controllers\VariationController;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\AuthenticatesAsApprovedUser;
use Tests\TestCase;

#[CoversClass(VariationController::class)]
final class VariationControllerTest extends TestCase
{
    use AuthenticatesAsApprovedUser;

    private VariationQueryRepositoryInterface&MockInterface $repository;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = Mockery::mock(VariationQueryRepositoryInterface::class);
        $this->app->instance(VariationQueryRepositoryInterface::class, $this->repository);
    }

    #[Override]
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    #[Test]
    public function enum_query_parameters_reach_the_repository_as_enums(): void
    {
        $this->repository->shouldReceive('paginate')
            ->once()
            ->with(Mockery::on(static fn(VariationListQueryParams $q): bool => $q->sortField === VariationSortField::Popularity
                && $q->sortDirection === SortDirection::Desc
                && $q->filters[VariationFilterField::PopularityBucket->value] === PopularityBucket::MostPopular))
            ->andReturn(PaginatedList::fromPage(items: [], total: 0, perPage: 500, currentPage: 1));

        $response = $this->asApprovedUser()
            ->getJson('/api/products/variations?sort_by=popularity&sort_direction=desc&popularity_bucket=most_popular');

        $response->assertStatus(200);
    }

    #[Test]
    public function omitted_sort_parameters_default_to_no_sort_field_ascending(): void
    {
        $this->repository->shouldReceive('paginate')
            ->once()
            ->with(Mockery::on(static fn(VariationListQueryParams $q): bool => $q->sortField === null
                && $q->sortDirection === SortDirection::Asc
                && $q->filters === []))
            ->andReturn(PaginatedList::fromPage(items: [], total: 0, perPage: 500, currentPage: 1));

        $response = $this->asApprovedUser()->getJson('/api/products/variations');

        $response->assertStatus(200);
    }

    #[Test]
    #[DataProvider('invalidEnumQueries')]
    public function an_unknown_enum_value_returns_422(string $query): void
    {
        $this->repository->shouldNotReceive('paginate');

        $response = $this->asApprovedUser()->getJson('/api/products/variations?' . $query);

        $response->assertStatus(422);
        $this->assertSame('validation_error', $response->json('error.type'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidEnumQueries(): array
    {
        return [
            'sort_by' => ['sort_by=colour'],
            'sort_direction' => ['sort_direction=sideways'],
            'popularity_bucket' => ['popularity_bucket=middling'],
        ];
    }
}
