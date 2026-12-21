<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\Api\Controllers;

use App\Application\Contracts\Catalog\CustomFieldRepositoryInterface;
use App\Application\Contracts\Shopwired\BrandUpdateClientInterface;
use App\Application\Contracts\Shopwired\CategoryUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductUpdateClientInterface;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldItemType;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldType;
use App\Domain\Catalog\CustomFields\ValueObjects\ConfiguredFieldDefinition;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldDefinition;
use App\Domain\ValueObjects\Uuid;
use App\Presentation\Http\Api\DTOs\UpdateCustomFieldsRequestDTO;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\SendsRoleTokens;
use Tests\TestCase;

#[CoversClass(UpdateCustomFieldsRequestDTO::class)]
final class CustomFieldNumericNameTest extends TestCase
{
    use SendsRoleTokens;

    private const string DEFINED_NUMERIC_FIELD = '2024';

    private const string UNDEFINED_NUMERIC_FIELD = '2025';

    /** @var array<string, class-string<ProductUpdateClientInterface|CategoryUpdateClientInterface|BrandUpdateClientInterface>> */
    private const array UPDATE_CLIENTS = [
        'products' => ProductUpdateClientInterface::class,
        'categories' => CategoryUpdateClientInterface::class,
        'brands' => BrandUpdateClientInterface::class,
    ];

    /** @var array<string, MockInterface> */
    private array $updateClients = [];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        // The update controllers also build ShopWired-backed sync use cases these tests never call.
        \config([
            'shopwired.api_key' => 'verify-placeholder',
            'shopwired.api_secret' => 'verify-placeholder',
        ]);

        $definitions = \array_map(self::definition(...), CustomFieldItemType::cases());
        $repository = Mockery::mock(CustomFieldRepositoryInterface::class);
        $repository->shouldReceive('findAll')->andReturn($definitions);
        $this->app->instance(CustomFieldRepositoryInterface::class, $repository);

        foreach (self::UPDATE_CLIENTS as $segment => $interface) {
            $this->updateClients[$segment] = Mockery::mock($interface);
            $this->app->instance($interface, $this->updateClients[$segment]);
        }

        $this->fakeSupabaseJwks();
    }

    #[Override]
    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function numericNameProvider(): iterable
    {
        foreach (\array_keys(self::UPDATE_CLIENTS) as $segment) {
            yield "{$segment} with a defined name" => [$segment, self::DEFINED_NUMERIC_FIELD];
            yield "{$segment} with an undefined name" => [$segment, self::UNDEFINED_NUMERIC_FIELD];
        }
    }

    #[Test]
    #[DataProvider('numericNameProvider')]
    public function manager_writing_a_numeric_field_name_gets_422_before_shopwired_is_called(string $segment, string $name): void
    {
        $this->updateClients[$segment]->shouldNotReceive('updateCustomFields');

        $this->asRole('manager')
            ->putJson("/api/{$segment}/1/custom-fields", ['custom_fields' => [$name => 'value']])
            ->assertUnprocessable()
            ->assertSee("The field name '{$name}' must not be numeric.", escape: false);
    }

    private static function definition(CustomFieldItemType $type): ConfiguredFieldDefinition
    {
        return new ConfiguredFieldDefinition(
            internalId: new Uuid('00000000-0000-4000-8000-000000000001'),
            base: new CustomFieldDefinition(
                shopwiredId: 1,
                name: self::DEFINED_NUMERIC_FIELD,
                type: CustomFieldType::Text,
                label: null,
                itemType: $type,
                sortOrder: null,
                allowedValues: null,
            ),
            generalSettings: null,
            productSettings: null,
        );
    }
}
