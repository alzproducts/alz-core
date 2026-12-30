<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Shopwired;

use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Shopwired\UseCases\ReconcileProductsUseCase;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Infrastructure\Shopwired\Clients\ProductClient;
use App\Infrastructure\Shopwired\Enums\ShopwiredTraffic;
use App\Infrastructure\Shopwired\Factories\ProductDomainFactory;
use App\Infrastructure\Shopwired\ShopwiredConfig;
use App\Infrastructure\Shopwired\ShopwiredErrorHandler;
use App\Infrastructure\Shopwired\ShopwiredHttpTransport;
use App\Infrastructure\Support\TransientLogThrottle;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Mockery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Log\NullLogger;
use Tests\Support\Shopwired\ScriptedLimiterRedis;
use Tests\TestCase;

#[CoversClass(ProductClient::class)]
#[CoversClass(ReconcileProductsUseCase::class)]
final class ProductIdReadTest extends TestCase
{
    private const int PAGE_SIZE = 100;

    private const string HTML_PAGE = '<html><body>Down for maintenance</body></html>';

    #[Test]
    #[TestWith([self::HTML_PAGE])]
    #[TestWith([''])]
    #[TestWith(['[{"id":101},{"id":1'])]
    #[TestWith(['{"message":"Something went wrong"}'])]
    #[TestWith(['{}'])]
    public function a_page_that_is_not_a_json_list_stops_the_id_read(string $secondPage): void
    {
        self::fakePages(self::productPage(1, 100), $secondPage);

        $this->expectException(InvalidApiResponseException::class);

        self::client()->getAllProductIds();
    }

    #[Test]
    #[TestWith(['[{"id":101},{"id":"102"}]'])]
    #[TestWith(['[{"id":101},{"title":"No id"}]'])]
    public function an_item_without_an_integer_id_stops_the_id_read(string $secondPage): void
    {
        self::fakePages(self::productPage(1, 100), $secondPage);

        $this->expectException(InvalidApiResponseException::class);

        self::client()->getAllProductIds();
    }

    #[Test]
    public function an_unreadable_page_deletes_no_products(): void
    {
        self::fakePages(self::productPage(1, 100), self::HTML_PAGE);
        $repository = Mockery::mock(ProductRepositoryInterface::class);
        $repository->allows('getAllExternalIds')->andReturn(\range(1, 150));
        $repository->shouldNotReceive('deleteByExternalIds');

        $this->expectException(InvalidApiResponseException::class);

        new ReconcileProductsUseCase(self::client(), $repository, new NullLogger())->execute();
    }

    #[Test]
    public function reads_the_ids_of_every_page(): void
    {
        self::fakePages(self::productPage(1, 100), self::productPage(101, 150));

        self::assertSame(\range(1, 150), self::client()->getAllProductIds());
    }

    #[Test]
    public function an_empty_last_page_ends_the_id_read(): void
    {
        self::fakePages(self::productPage(1, 100), '[]');

        self::assertSame(\range(1, 100), self::client()->getAllProductIds());
    }

    private static function fakePages(string ...$pages): void
    {
        Http::fake(static fn(Request $request) => Http::response(
            $pages[\intdiv((int) $request->data()['offset'], self::PAGE_SIZE)],
        ));
    }

    private static function productPage(int $firstId, int $lastId): string
    {
        return \json_encode(
            \array_map(static fn(int $id): array => ['id' => $id], \range($firstId, $lastId)),
            \JSON_THROW_ON_ERROR,
        );
    }

    private static function client(): ProductClient
    {
        $transport = new ShopwiredHttpTransport(
            new ShopwiredConfig(apiKey: 'key', apiSecret: 'secret'),
            new ShopwiredErrorHandler(\app(TransientLogThrottle::class)),
            ScriptedLimiterRedis::limiter(),
            ShopwiredTraffic::Background,
        );

        return new ProductClient($transport, new ProductDomainFactory());
    }
}
