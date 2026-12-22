<?php

declare(strict_types=1);

namespace Tests\Unit\Application\QuickBooks\OrderSync\UseCases;

use App\Application\Contracts\QuickBooks\OrderSyncSettingsInterface;
use App\Application\Contracts\QuickBooks\OrderSyncSourceQueryRepositoryInterface;
use App\Application\Contracts\QuickBooks\QuickBooksOrderPostingInterface;
use App\Application\QuickBooks\OrderSync\DTOs\DocumentRunLabelsDTO;
use App\Application\QuickBooks\OrderSync\DTOs\DuplicateDocNumberDTO;
use App\Application\QuickBooks\OrderSync\DTOs\ExistingDocumentDTO;
use App\Application\QuickBooks\OrderSync\Results\DocumentLookupResult;
use App\Application\QuickBooks\OrderSync\UseCases\AuditDuplicateDocNumbersUseCase;
use App\Application\QuickBooks\Services\QuickBooksTokenService;
use App\Domain\Access\ValueObjects\ApiKeyToken;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\QuickBooks\OrderSync\Enums\DocType;
use App\Domain\Shared\ValueObjects\Deadline;
use DateTimeImmutable;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Tests\Support\SameValue;
use Tests\Unit\Infrastructure\QuickBooks\RecordingLogger;

#[CoversClass(AuditDuplicateDocNumbersUseCase::class)]
#[Group('bypass-finals')]
final class AuditDuplicateDocNumbersUseCaseTest extends TestCase
{
    private const string PREFIX = 'T-';

    private OrderSyncSourceQueryRepositoryInterface&Stub $sourceOrders;

    private OrderSyncSettingsInterface&Stub $settings;

    private QuickBooksTokenService&Stub $tokens;

    private QuickBooksOrderPostingInterface&Stub $posting;

    private RecordingLogger $logger;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->sourceOrders = $this->createStub(OrderSyncSourceQueryRepositoryInterface::class);
        $this->settings = $this->createStub(OrderSyncSettingsInterface::class);
        $this->settings->method('runLabels')->willReturn(new DocumentRunLabelsDTO(self::PREFIX, ''));
        $this->tokens = $this->createStub(QuickBooksTokenService::class);
        $this->posting = $this->createStub(QuickBooksOrderPostingInterface::class);
        $this->logger = new RecordingLogger();
    }

    #[Test]
    public function it_reports_only_doc_numbers_with_more_than_one_document_and_counts_them(): void
    {
        $this->sourceOrders->method('referencesPlacedIn')->willReturn([1001, 1002, 1003]);
        $this->tokens->method('accessToken')->willReturn(new ApiKeyToken('token'));
        $duplicateInvoice = self::document('T-A1001', 'q1', DocType::Invoice);
        $duplicateReceipt = self::document('T-A1001', 'q2', DocType::SalesReceipt);
        $single = self::document('T-A1002', 'q3', DocType::Invoice);
        $this->posting->method('findDocuments')->willReturn(new DocumentLookupResult([$duplicateInvoice, $single, $duplicateReceipt]));

        $result = $this->useCase()->execute(new DateTimeImmutable('2031-07-01'), new DateTimeImmutable('2031-07-03'));

        self::assertSame(3, $result->ordersChecked);
        SameValue::assert([new DuplicateDocNumberDTO('T-A1001', [$duplicateInvoice, $duplicateReceipt])], $result->duplicates);
        self::assertSame(['orders_checked' => 3, 'duplicate_doc_numbers' => 1, 'duplicate_documents' => 2], $result->counts());
    }

    #[Test]
    public function it_finds_no_duplicates_when_every_doc_number_has_zero_or_one_document(): void
    {
        $this->sourceOrders->method('referencesPlacedIn')->willReturn([5, 6]);
        $this->tokens->method('accessToken')->willReturn(new ApiKeyToken('token'));
        $this->posting->method('findDocuments')->willReturn(new DocumentLookupResult([self::document('T-A5', 'q1', DocType::Invoice)]));

        $result = $this->useCase()->execute(new DateTimeImmutable('2031-07-01'), new DateTimeImmutable('2031-07-01'));

        self::assertSame(2, $result->ordersChecked);
        self::assertSame([], $result->duplicates);
        self::assertSame(['orders_checked' => 2, 'duplicate_doc_numbers' => 0, 'duplicate_documents' => 0], $result->counts());
    }

    #[Test]
    public function it_matches_doc_numbers_ignoring_case_and_surrounding_whitespace(): void
    {
        $this->sourceOrders->method('referencesPlacedIn')->willReturn([77]);
        $this->tokens->method('accessToken')->willReturn(new ApiKeyToken('token'));
        $upper = self::document('T-A77', 'q1', DocType::Invoice);
        $loose = self::document(' t-a77 ', 'q2', DocType::SalesReceipt);
        $this->posting->method('findDocuments')->willReturn(new DocumentLookupResult([$upper, $loose]));

        $result = $this->useCase()->execute(new DateTimeImmutable('2031-07-01'), new DateTimeImmutable('2031-07-01'));

        SameValue::assert([new DuplicateDocNumberDTO('T-A77', [$upper, $loose])], $result->duplicates);
    }

    #[Test]
    public function it_asks_for_orders_from_the_start_of_the_first_day_to_the_start_of_the_day_after_the_last(): void
    {
        /** @var list<array{string, string}> $bounds */
        $bounds = [];
        $this->sourceOrders = $this->createMock(OrderSyncSourceQueryRepositoryInterface::class);
        $this->sourceOrders->expects(self::once())->method('referencesPlacedIn')->willReturnCallback(
            static function (DateTimeImmutable $from, DateTimeImmutable $before) use (&$bounds): array {
                $bounds[] = [$from->format('Y-m-d H:i:s T'), $before->format('Y-m-d H:i:s T')];

                return [];
            },
        );

        $result = $this->useCase()->execute(new DateTimeImmutable('2031-07-01 15:30:00'), new DateTimeImmutable('2031-07-03 08:00:00'));

        self::assertSame([['2031-07-01 00:00:00 BST', '2031-07-04 00:00:00 BST']], $bounds);
        self::assertSame(0, $result->ordersChecked);
        self::assertSame([], $result->duplicates);
    }

    #[Test]
    public function it_prefixes_each_reference_with_the_run_prefix_and_the_reference_letter(): void
    {
        $this->sourceOrders->method('referencesPlacedIn')->willReturn([42, 7]);
        $this->tokens->method('accessToken')->willReturn(new ApiKeyToken('token'));
        $this->posting = $this->createMock(QuickBooksOrderPostingInterface::class);
        $requested = [];
        $this->posting->expects(self::once())->method('findDocuments')->willReturnCallback(
            static function (ApiKeyToken $token, array $docNumbers) use (&$requested): DocumentLookupResult {
                $requested = $docNumbers;

                return new DocumentLookupResult([]);
            },
        );

        $this->useCase()->execute(new DateTimeImmutable('2031-07-01'), new DateTimeImmutable('2031-07-01'));

        self::assertSame(['T-A42', 'T-A7'], $requested);
    }

    #[Test]
    public function it_looks_documents_up_in_chunks_of_100_fetching_a_token_for_each_chunk(): void
    {
        $this->sourceOrders->method('referencesPlacedIn')->willReturn(\range(1, 250));
        $this->tokens = $this->createMock(QuickBooksTokenService::class);
        $this->tokens->expects(self::exactly(3))->method('accessToken')->willReturn(new ApiKeyToken('token'));
        $this->posting = $this->createMock(QuickBooksOrderPostingInterface::class);
        /** @var list<list<string>> $chunks */
        $chunks = [];
        $this->posting->expects(self::exactly(3))->method('findDocuments')->willReturnCallback(
            static function (ApiKeyToken $token, array $docNumbers) use (&$chunks): DocumentLookupResult {
                $chunks[] = $docNumbers;

                return new DocumentLookupResult([]);
            },
        );

        $result = $this->useCase()->execute(new DateTimeImmutable('2031-07-01'), new DateTimeImmutable('2031-07-02'));

        self::assertSame([100, 100, 50], \array_map(\count(...), $chunks));
        self::assertSame('T-A1', $chunks[0][0]);
        self::assertSame('T-A100', $chunks[0][99]);
        self::assertSame('T-A101', $chunks[1][0]);
        self::assertSame('T-A250', $chunks[2][49]);
        self::assertSame(250, $result->ordersChecked);
    }

    #[Test]
    public function it_collects_duplicates_across_chunks_in_order(): void
    {
        $this->sourceOrders->method('referencesPlacedIn')->willReturn(\range(1, 150));
        $this->tokens->method('accessToken')->willReturn(new ApiKeyToken('token'));
        $first = [self::document('T-A3', 'q1', DocType::Invoice), self::document('T-A3', 'q2', DocType::Invoice)];
        $second = [self::document('T-A120', 'q3', DocType::SalesReceipt), self::document('T-A120', 'q4', DocType::Invoice), self::document('T-A120', 'q5', DocType::Invoice)];
        $this->posting->method('findDocuments')->willReturnOnConsecutiveCalls(new DocumentLookupResult($first), new DocumentLookupResult($second));

        $result = $this->useCase()->execute(new DateTimeImmutable('2031-07-01'), new DateTimeImmutable('2031-07-02'));

        SameValue::assert([new DuplicateDocNumberDTO('T-A3', $first), new DuplicateDocNumberDTO('T-A120', $second)], $result->duplicates);
        self::assertSame(['orders_checked' => 150, 'duplicate_doc_numbers' => 2, 'duplicate_documents' => 5], $result->counts());
    }

    #[Test]
    public function it_gives_each_lookup_a_five_minute_deadline_from_now(): void
    {
        $this->sourceOrders->method('referencesPlacedIn')->willReturn([1]);
        $this->tokens->method('accessToken')->willReturn(new ApiKeyToken('token'));
        $deadline = null;
        $this->posting->method('findDocuments')->willReturnCallback(
            static function (ApiKeyToken $token, array $docNumbers, Deadline $given) use (&$deadline): DocumentLookupResult {
                $deadline = $given;

                return new DocumentLookupResult([]);
            },
        );

        $this->useCase()->execute(new DateTimeImmutable('2031-07-01'), new DateTimeImmutable('2031-07-01'));

        self::assertInstanceOf(Deadline::class, $deadline);
        $secondsLeft = $deadline->secondsLeft(new DateTimeImmutable());
        self::assertGreaterThan(295.0, $secondsLeft);
        self::assertLessThanOrEqual(300.0, $secondsLeft);
    }

    #[Test]
    public function it_forgets_the_access_token_and_rethrows_when_authentication_has_expired(): void
    {
        $this->sourceOrders->method('referencesPlacedIn')->willReturn([1, 2]);
        $this->tokens = $this->createMock(QuickBooksTokenService::class);
        $this->tokens->method('accessToken')->willReturn(new ApiKeyToken('token'));
        $expired = new AuthenticationExpiredException('QuickBooks');
        $this->posting->method('findDocuments')->willThrowException($expired);
        $this->tokens->expects(self::once())->method('forgetAccessToken');

        try {
            $this->useCase()->execute(new DateTimeImmutable('2031-07-01'), new DateTimeImmutable('2031-07-01'));
            self::fail('Expected AuthenticationExpiredException');
        } catch (AuthenticationExpiredException $thrown) {
            self::assertSame($expired, $thrown);
        }

        self::assertSame(['info'], $this->logger->levels);
    }

    #[Test]
    public function it_logs_the_audited_range_and_then_the_resulting_counts(): void
    {
        $this->sourceOrders->method('referencesPlacedIn')->willReturn([1, 2, 3]);
        $this->tokens->method('accessToken')->willReturn(new ApiKeyToken('token'));
        $this->posting->method('findDocuments')->willReturn(new DocumentLookupResult([
            self::document('T-A2', 'q1', DocType::Invoice),
            self::document('T-A2', 'q2', DocType::Invoice),
        ]));

        $this->useCase()->execute(new DateTimeImmutable('2031-07-01 10:00:00'), new DateTimeImmutable('2031-07-03 10:00:00'));

        self::assertSame(['info', 'info'], $this->logger->levels);
        self::assertSame(['Auditing QuickBooks duplicate document numbers', ['from' => '2031-07-01', 'to' => '2031-07-03']], $this->logger->records[0]);
        self::assertSame(
            ['Audited QuickBooks duplicate document numbers', ['counts' => ['orders_checked' => 3, 'duplicate_doc_numbers' => 1, 'duplicate_documents' => 2]]],
            $this->logger->records[1],
        );
    }

    private function useCase(): AuditDuplicateDocNumbersUseCase
    {
        return new AuditDuplicateDocNumbersUseCase($this->sourceOrders, $this->settings, $this->tokens, $this->posting, $this->logger);
    }

    /**
     * @param non-empty-string $qboId
     */
    private static function document(string $docNumber, string $qboId, DocType $type): ExistingDocumentDTO
    {
        return new ExistingDocumentDTO($docNumber, $qboId, $type);
    }
}
