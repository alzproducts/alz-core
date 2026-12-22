<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Catalog\Services;

use App\Application\Catalog\Services\AdminOnlyFieldLookupService;
use App\Application\Contracts\Catalog\CustomFieldRepositoryInterface;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldItemType;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldType;
use App\Domain\Catalog\CustomFields\ValueObjects\ConfiguredFieldDefinition;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldDefinition;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldGeneralSettings;
use App\Domain\ValueObjects\Uuid;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(AdminOnlyFieldLookupService::class)]
final class AdminOnlyFieldLookupServiceTest extends TestCase
{
    private CustomFieldRepositoryInterface&MockInterface $repository;

    private AdminOnlyFieldLookupService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = Mockery::mock(CustomFieldRepositoryInterface::class);
        $this->repository->shouldReceive('findByItemType')->with(CustomFieldItemType::Product)->andReturn([
            self::definition(1, 'public_note', adminOnly: false),
            self::definition(2, 'secret', adminOnly: true),
            self::definition(3, 'cost_note', adminOnly: true),
            self::definition(4, 'no_settings', adminOnly: null),
            self::definition(5, 'secret', adminOnly: false),
        ]);

        $this->service = new AdminOnlyFieldLookupService($this->repository);
    }

    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    #[Test]
    public function it_returns_the_first_submitted_admin_only_name_in_submission_order(): void
    {
        self::assertSame(
            'cost_note',
            $this->service->firstAdminOnlyName(CustomFieldItemType::Product, ['public_note', 'cost_note', 'secret']),
        );
    }

    #[Test]
    public function it_returns_null_when_no_submitted_name_is_admin_only(): void
    {
        self::assertNull(
            $this->service->firstAdminOnlyName(CustomFieldItemType::Product, ['public_note', 'no_settings', 'unknown']),
        );
    }

    #[Test]
    public function it_lists_every_name_with_an_admin_only_definition_despite_a_later_public_duplicate(): void
    {
        self::assertSame(['secret', 'cost_note'], $this->service->adminOnlyNames(CustomFieldItemType::Product));
    }

    #[Test]
    public function it_skips_the_definition_lookup_for_an_empty_submission(): void
    {
        $repository = Mockery::mock(CustomFieldRepositoryInterface::class);
        $repository->shouldNotReceive('findByItemType');

        self::assertNull((new AdminOnlyFieldLookupService($repository))->firstAdminOnlyName(CustomFieldItemType::Product, []));
    }

    private static function definition(int $id, string $name, ?bool $adminOnly): ConfiguredFieldDefinition
    {
        return new ConfiguredFieldDefinition(
            internalId: new Uuid(\sprintf('00000000-0000-4000-8000-%012d', $id)),
            base: new CustomFieldDefinition(
                shopwiredId: $id,
                name: $name,
                type: CustomFieldType::Text,
                label: $name,
                itemType: CustomFieldItemType::Product,
                sortOrder: $id,
                allowedValues: null,
            ),
            generalSettings: $adminOnly === null ? null : new CustomFieldGeneralSettings(
                tooltip: null,
                selectType: null,
                suggestCommonData: null,
                adminOnly: $adminOnly,
                validationRule: null,
            ),
            productSettings: null,
        );
    }
}
