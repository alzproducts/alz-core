<?php

declare(strict_types=1);

namespace Tests\Unit\Application\QuickBooks\OrderSync\Services;

use App\Application\Contracts\QuickBooks\QuickBooksMappingRepositoryInterface;
use App\Application\Contracts\QuickBooks\QuickBooksOrderPostingInterface;
use App\Application\QuickBooks\Mappings\DTOs\ResolvedMappingRefsDTO;
use App\Application\QuickBooks\OrderSync\DTOs\BuiltOrderDTO;
use App\Application\QuickBooks\OrderSync\DTOs\ClaimedOrderDTO;
use App\Application\QuickBooks\OrderSync\DTOs\CustomerDraftDTO;
use App\Application\QuickBooks\OrderSync\DTOs\CustomerMatchDTO;
use App\Application\QuickBooks\OrderSync\DTOs\CustomerResolutionDTO;
use App\Application\QuickBooks\OrderSync\DTOs\InvoiceDraftDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncClaimDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncOutcomeDTO;
use App\Application\QuickBooks\OrderSync\DTOs\SalesReceiptDraftDTO;
use App\Application\QuickBooks\OrderSync\DTOs\SourceOrderRowDTO;
use App\Application\QuickBooks\OrderSync\DTOs\SyncFailureDTO;
use App\Application\QuickBooks\OrderSync\Enums\CustomerFailureKind;
use App\Application\QuickBooks\OrderSync\Enums\MappingKey;
use App\Application\QuickBooks\OrderSync\Enums\SyncOutcome;
use App\Application\QuickBooks\OrderSync\Results\CustomerResolutionResult;
use App\Application\QuickBooks\OrderSync\Results\ItemLookupResult;
use App\Application\QuickBooks\OrderSync\Results\OrderItemsResult;
use App\Application\QuickBooks\OrderSync\Results\OrderReadyResult;
use App\Application\QuickBooks\OrderSync\Services\OrderSyncResolutionService;
use App\Application\QuickBooks\OrderSync\Transformers\ResolvedRefsTransformer;
use App\Domain\Access\ValueObjects\ApiKeyToken;
use App\Domain\Catalog\Order\ValueObjects\OrderLifecycleStatus;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\QuickBooks\Exceptions\QuickBooksDeadlineExceededException;
use App\Domain\QuickBooks\OrderSync\Enums\FixedRefKey;
use App\Domain\QuickBooks\OrderSync\Enums\TaxKey;
use App\Domain\Shared\ValueObjects\Deadline;
use DateTimeImmutable;
use LogicException;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Unit\Application\QuickBooks\OrderSync\DocumentDraftFixture;
use Tests\Unit\Application\QuickBooks\OrderSync\SyncOrderFixture;

#[CoversClass(OrderSyncResolutionService::class)]
#[CoversClass(ResolvedRefsTransformer::class)]
final class OrderSyncResolutionServiceTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    private const string REALM = 'realm-1';

    private MockInterface&QuickBooksOrderPostingInterface $posting;

    private MockInterface&QuickBooksMappingRepositoryInterface $mappings;

    private ApiKeyToken $token;

    private Deadline $deadline;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->posting = Mockery::mock(QuickBooksOrderPostingInterface::class);
        $this->mappings = Mockery::mock(QuickBooksMappingRepositoryInterface::class);
        $this->token = new ApiKeyToken('test-access-token');
        $this->deadline = Deadline::at(new DateTimeImmutable('2026-11-01 10:00:20+00'));
    }

    #[Test]
    public function with_items_makes_no_lookup_for_no_orders(): void
    {
        $this->posting->shouldNotReceive('findItems');

        $result = $this->service()->withItems($this->token, [], $this->deadline);

        self::assertSame([], $result->open);
        self::assertSame([], $result->settled);
        self::assertNull($result->items);
    }

    #[Test]
    public function with_items_looks_up_each_sku_once_and_keeps_orders_whose_items_all_exist(): void
    {
        $items = self::items(['SKU-A', 'SKU-B']);
        $this->posting->shouldReceive('findItems')->once()
            ->withArgs(fn(ApiKeyToken $token, array $skus, Deadline $deadline): bool
                => $token === $this->token
                    && \array_map(static fn(Sku $sku): string => $sku->value, $skus) === ['SKU-A', 'SKU-B']
                    && $deadline === $this->deadline)
            ->andReturn($items);
        $orders = [self::built(1), self::built(2)];

        $result = $this->service()->withItems($this->token, $orders, $this->deadline);

        self::assertSame($orders, $result->open);
        self::assertSame([], $result->settled);
        self::assertSame($items, $result->items);
    }

    #[Test]
    public function with_items_fails_an_order_with_a_line_whose_item_is_missing(): void
    {
        $this->posting->shouldReceive('findItems')->once()->andReturn(self::items(['SKU-A']));

        $result = $this->service()->withItems($this->token, [self::built(1)], $this->deadline);

        self::assertSame([], $result->open);
        self::assertNull($result->items);
        self::assertSame(['item_missing'], self::summary($result->settled));
        self::assertSame(SyncOutcome::Failed, $result->settled[0]->outcome);
    }

    #[Test]
    public function with_items_releases_every_order_when_quickbooks_is_unavailable(): void
    {
        $this->posting->shouldReceive('findItems')->once()->andThrow(new ExternalServiceUnavailableException('QuickBooks'));

        $result = $this->service()->withItems($this->token, [self::built(1), self::built(2)], $this->deadline);

        self::assertSame([], $result->open);
        self::assertNull($result->items);
        self::assertSame(['qbo_unavailable', 'qbo_unavailable'], self::summary($result->settled));
        self::assertSame([SyncOutcome::NotAttempted, SyncOutcome::NotAttempted], self::outcomeKinds($result->settled));
    }

    #[Test]
    public function ready_does_nothing_when_no_items_were_found(): void
    {
        $this->mappings->shouldNotReceive('resolvedRefs');
        $this->posting->shouldNotReceive('findOrCreateCustomers');

        $result = $this->service()->ready($this->token, self::REALM, OrderItemsResult::of([], null), $this->deadline);

        self::assertSame([], $result->ready);
        self::assertSame([], $result->settled);
    }

    #[Test]
    public function ready_reads_mappings_before_creating_any_customer(): void
    {
        $this->mappings->shouldReceive('resolvedRefs')->once()->with(self::REALM)
            ->andThrow(new DatabaseOperationFailedException('read mappings', 'down'));
        $this->posting->shouldNotReceive('findOrCreateCustomers');

        $this->expectException(DatabaseOperationFailedException::class);

        $this->ready([self::built(1)]);
    }

    #[Test]
    public function ready_builds_invoice_refs_with_default_terms_for_a_customer_without_terms(): void
    {
        $this->mappings->shouldReceive('resolvedRefs')->once()->with(self::REALM)->andReturn(self::fullMappings());
        $this->expectCustomers(CustomerResolutionDTO::matched('Jo Bloggs', self::match(salesTermRef: null)));

        $result = $this->ready([self::built(1)]);

        self::assertSame([], $result->settled);
        self::assertCount(1, $result->ready);
        $refs = $result->ready[0]->document->refs;
        self::assertSame('cust-9', $refs->customerId);
        self::assertSame('terms-default', $refs->termsId);
        self::assertSame('po-field', $refs->poNumberFieldId);
        self::assertSame('txn-field', $refs->transactionIdFieldId);
        self::assertNull($refs->paymentMethodId);
        self::assertNull($refs->depositAccountId);
        self::assertSame('tax-std', $refs->taxCodeIdFor(TaxKey::Standard));
        self::assertSame('tax-zero', $refs->taxCodeIdFor(TaxKey::Zero));
        self::assertNull($refs->taxCodeIdFor(TaxKey::EuGoods));
        self::assertSame('dept-1', $refs->fixedRefIdFor(FixedRefKey::Department));
        self::assertSame('class-1', $refs->fixedRefIdFor(FixedRefKey::SalesClass));
        self::assertSame('item-SKU-A', $refs->itemIdFor(Sku::fromString('SKU-A')));
    }

    #[Test]
    public function ready_keeps_a_customers_own_sales_terms_on_an_invoice(): void
    {
        $this->mappings->shouldReceive('resolvedRefs')->once()->andReturn(self::fullMappings());
        $this->expectCustomers(CustomerResolutionDTO::matched('Jo Bloggs', self::match(salesTermRef: 'terms-own')));

        $result = $this->ready([self::built(1)]);

        self::assertSame('terms-own', $result->ready[0]->document->refs->termsId);
    }

    #[Test]
    public function ready_builds_receipt_refs_from_the_payment_mappings(): void
    {
        $this->mappings->shouldReceive('resolvedRefs')->once()->andReturn(self::fullMappings());
        $this->expectCustomers(CustomerResolutionDTO::matched('Jo Bloggs', self::match(salesTermRef: null)));

        $result = $this->ready([self::built(1, DocumentDraftFixture::receipt())]);

        self::assertCount(1, $result->ready);
        $refs = $result->ready[0]->document->refs;
        self::assertNull($refs->termsId);
        self::assertSame('pm-paypal', $refs->paymentMethodId);
        self::assertSame('acct-paypal', $refs->depositAccountId);
    }

    #[Test]
    public function ready_fails_an_order_whose_customer_could_not_be_used(): void
    {
        $this->mappings->shouldReceive('resolvedRefs')->once()->andReturn(self::fullMappings());
        $this->expectCustomers(CustomerResolutionDTO::failed('Jo Bloggs', CustomerFailureKind::Inactive));

        $result = $this->ready([self::built(1)]);

        self::assertSame([], $result->ready);
        self::assertSame(['qbo_validation'], self::summary($result->settled));
        self::assertSame(SyncOutcome::Failed, $result->settled[0]->outcome);
    }

    #[Test]
    public function ready_fails_an_order_when_a_mapping_it_needs_is_missing(): void
    {
        $mappings = self::fullMappingIds();
        unset($mappings[MappingKey::DefaultTerms->value]);
        $this->mappings->shouldReceive('resolvedRefs')->once()->andReturn(new ResolvedMappingRefsDTO($mappings));
        $this->expectCustomers(CustomerResolutionDTO::matched('Jo Bloggs', self::match(salesTermRef: null)));

        $result = $this->ready([self::built(1)]);

        self::assertSame([], $result->ready);
        self::assertSame(['mapping_missing'], self::summary($result->settled));
    }

    #[Test]
    public function ready_releases_every_order_when_the_customer_call_runs_out_of_time(): void
    {
        $this->mappings->shouldReceive('resolvedRefs')->once()->andReturn(self::fullMappings());
        $this->posting->shouldReceive('findOrCreateCustomers')->once()->andThrow(new QuickBooksDeadlineExceededException(0.5));

        $result = $this->ready([self::built(1), self::built(2)]);

        self::assertSame([], $result->ready);
        self::assertSame(['deadline_exceeded', 'deadline_exceeded'], self::summary($result->settled));
        self::assertSame([SyncOutcome::NotAttempted, SyncOutcome::NotAttempted], self::outcomeKinds($result->settled));
    }

    #[Test]
    public function ready_refuses_a_customer_resolution_that_omits_an_order(): void
    {
        $this->mappings->shouldReceive('resolvedRefs')->once()->andReturn(self::fullMappings());
        $this->expectCustomers(CustomerResolutionDTO::matched('Someone Else', self::match(salesTermRef: null)));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Every draft customer has a resolution');

        $this->ready([self::built(1)]);
    }

    private function service(): OrderSyncResolutionService
    {
        return new OrderSyncResolutionService($this->posting, $this->mappings);
    }

    /**
     * @param list<BuiltOrderDTO> $built
     */
    private function ready(array $built): OrderReadyResult
    {
        return $this->service()->ready($this->token, self::REALM, OrderItemsResult::of($built, self::items(['SKU-A', 'SKU-B'])), $this->deadline);
    }

    private function expectCustomers(CustomerResolutionDTO ...$resolutions): void
    {
        $this->posting->shouldReceive('findOrCreateCustomers')->once()
            ->withArgs(static fn(ApiKeyToken $token, array $drafts): bool
                => \array_map(static fn(CustomerDraftDTO $draft): string => $draft->displayName, $drafts) === ['Jo Bloggs'])
            ->andReturn(CustomerResolutionResult::of(\array_values($resolutions)));
    }

    /**
     * @param list<string> $found
     */
    private static function items(array $found): ItemLookupResult
    {
        return ItemLookupResult::fromMatches(
            [Sku::fromString('SKU-A'), Sku::fromString('SKU-B')],
            \array_map(static fn(string $sku): array => ['name' => $sku, 'id' => 'item-' . $sku], $found),
        );
    }

    private static function match(?string $salesTermRef): CustomerMatchDTO
    {
        return new CustomerMatchDTO('cust-9', 'Jo Bloggs', $salesTermRef, 'GBP');
    }

    /**
     * @return array<string, string>
     */
    private static function fullMappingIds(): array
    {
        return [
            MappingKey::TaxStandard->value => 'tax-std',
            MappingKey::TaxZero->value => 'tax-zero',
            MappingKey::Department->value => 'dept-1',
            MappingKey::SalesClass->value => 'class-1',
            MappingKey::DefaultTerms->value => 'terms-default',
            MappingKey::PoNumberField->value => 'po-field',
            MappingKey::TransactionIdField->value => 'txn-field',
            MappingKey::PaymentMethodPayPal->value => 'pm-paypal',
            MappingKey::DepositAccountPayPal->value => 'acct-paypal',
        ];
    }

    private static function fullMappings(): ResolvedMappingRefsDTO
    {
        return new ResolvedMappingRefsDTO(self::fullMappingIds());
    }

    /**
     * @param list<OrderSyncOutcomeDTO> $outcomes
     *
     * @return list<string>
     */
    private static function summary(array $outcomes): array
    {
        return \array_map(
            static fn(OrderSyncOutcomeDTO $outcome): string
                => $outcome->detail instanceof SyncFailureDTO ? $outcome->detail->code->value : $outcome->outcome->value,
            $outcomes,
        );
    }

    /**
     * @param list<OrderSyncOutcomeDTO> $outcomes
     *
     * @return list<SyncOutcome>
     */
    private static function outcomeKinds(array $outcomes): array
    {
        return \array_map(static fn(OrderSyncOutcomeDTO $outcome): SyncOutcome => $outcome->outcome, $outcomes);
    }

    private static function built(int $reference, InvoiceDraftDTO|SalesReceiptDraftDTO|null $draft = null): BuiltOrderDTO
    {
        return new BuiltOrderDTO(self::claimed($reference), $draft ?? DocumentDraftFixture::invoice());
    }

    private static function claimed(int $reference): ClaimedOrderDTO
    {
        return new ClaimedOrderDTO(
            new SourceOrderRowDTO(
                reference: $reference,
                externalId: $reference,
                createdAt: new DateTimeImmutable('2026-11-01 10:00:00+00'),
                status: OrderLifecycleStatus::Processing,
                paymentMethod: 'card',
                billing: SyncOrderFixture::contact(),
                billingEmail: 'buyer@example.test',
                billingPhone: '',
                delivery: SyncOrderFixture::contact(),
                shippingMethod: 'Next Day',
                shippingTotalNet: '0',
                shippingVatRate: null,
                comments: '',
                transactionId: '',
                lines: [],
            ),
            new OrderSyncClaimDTO("sync-{$reference}", "token-{$reference}", 1, new DateTimeImmutable('2026-11-01 10:05:00+00'), null),
            false,
        );
    }
}
