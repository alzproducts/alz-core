<?php

declare(strict_types=1);

namespace Tests\Advanced\QuickBooksCustomers;

use App\Application\QuickBooks\OrderSync\Enums\CustomerFailureKind;
use App\Domain\Access\ValueObjects\ApiKeyToken;
use App\Infrastructure\QuickBooks\QuickBooksConfig;
use App\Infrastructure\QuickBooks\QuickBooksCurlHttpClient;
use App\Infrastructure\QuickBooks\QuickBooksCustomerProvisioner;
use App\Infrastructure\QuickBooks\QuickBooksDataServiceFactory;
use App\Infrastructure\QuickBooks\QuickBooksDataServiceSession;
use App\Infrastructure\QuickBooks\QuickBooksEnvironment;
use App\Infrastructure\QuickBooks\QuickBooksRateLimitBucket;
use App\Infrastructure\QuickBooks\QuickBooksRateLimiter;
use App\Infrastructure\QuickBooks\QuickBooksRestHandlerSeam;
use App\Infrastructure\QuickBooks\QuickBooksTransport;
use App\Infrastructure\Support\TransientLogThrottle;
use Closure;
use DG\BypassFinals;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\CacheManager;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Redis\Factory as RedisFactory;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Tests\Advanced\Runner\AbstractPropertyTestCase;
use Tests\Advanced\Runner\WholeNumber;
use Tests\Support\BypassFinals\BypassFinalsSwitch;

/**
 * Known gap, left out: two overlapping runs that both create the same new name.
 */
#[CoversNothing]
#[Group(BypassFinalsSwitch::GROUP)]
final class QuickBooksCustomerProperties extends AbstractPropertyTestCase
{
    private const int STEPS = 5;

    private const int SHARED_PIECES = 3;

    #[Override]
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        // intentional: the factory is final and builds its own curl handle, and the advanced run has no BypassFinals extension.
        BypassFinals::allowPaths(['*/app/Infrastructure/QuickBooks/QuickBooksDataServiceFactory.php']);
        BypassFinals::enable();
        \class_exists(QuickBooksDataServiceFactory::class);

        // intentional: BypassFinals leaks memory on every file operation, and the SDK makes some on each call.
        \stream_wrapper_restore('file');
    }

    #[Test]
    public function each_order_gets_the_customer_who_holds_its_name(): void
    {
        $this->checkEachSync(static function (SyncRun $run, QuickBooksCompany $now): void {
            foreach ($run->finished() ? $run->names : [] as $name) {
                $holder = $now->holderOf($name);

                self::assertSame(
                    $holder?->kind === HolderKind::ActiveCustomer ? $holder->id : null,
                    $run->customerIdOf($name),
                    "Customer id of {$name}",
                );
            }
        });
    }

    #[Test]
    public function a_name_nobody_holds_is_created_once(): void
    {
        $this->checkEachSync(static function (SyncRun $run): void {
            foreach ($run->names as $name) {
                if (! $run->atLookup->hasCustomer($name)) {
                    $creates = $run->createsOf($name);

                    self::assertLessThanOrEqual(1, $creates, "Creates of {$name}");
                    self::assertSame($run->finished() ? 1 : $creates, $creates, "Creates of {$name}");
                }
            }
        });
    }

    #[Test]
    public function a_name_somebody_holds_is_never_created(): void
    {
        $this->checkEachSync(static function (SyncRun $run): void {
            foreach ($run->names as $name) {
                if ($run->atLookup->hasCustomer($name)) {
                    self::assertSame(0, $run->createsOf($name), "Creates of {$name}");
                }
            }
        });
    }

    #[Test]
    public function a_new_customer_holds_the_orders_details(): void
    {
        $sync = $this->customerSync();

        $this->property(
            static function (array $codes) use ($sync): void {
                /** @var array{int, list<int>} $codes */
                [$nameCode, $detailCodes] = $codes;
                $name = CodedText::of($nameCode);
                $details = CodedDraft::details($detailCodes);
                $company = new QuickBooksCompany();

                $sync->run($company, [CodedDraft::of($name, $details)], PlannedFault::none());

                $customer = $company->holderOf($name);
                self::assertSame($name, $customer?->displayName);
                foreach (CodedDraft::FIELDS as $field) {
                    self::assertSame($details[$field] ?? null, $customer->details[$field] ?? null, $field);
                }
            },
            new OneAtATime(
                WholeNumber::between(0, CodedText::highest()),
                OneAtATime::times(\count(CodedDraft::FIELDS), WholeNumber::between(0, CodedText::highest() + 1)),
            ),
        );
    }

    #[Test]
    public function an_inactive_customer_fails_its_name(): void
    {
        $this->checkEachSync(self::assertFailsAs(CustomerFailureKind::Inactive, HolderKind::InactiveCustomer), HolderKind::InactiveCustomer);
    }

    #[Test]
    public function a_suppliers_name_fails_as_a_clash(): void
    {
        $this->checkEachSync(self::assertFailsAs(CustomerFailureKind::NameClash, HolderKind::Supplier), HolderKind::Supplier);
    }

    #[Test]
    public function a_failed_name_leaves_the_others_resolved(): void
    {
        $this->checkEachSync(static function (SyncRun $run, QuickBooksCompany $now): void {
            foreach ($run->finished() ? $run->names : [] as $name) {
                if (\in_array($run->atLookup->holderOf($name)?->kind, [null, HolderKind::ActiveCustomer], true)) {
                    self::assertSame($now->holderOf($name)->id ?? 'nobody', $run->customerIdOf($name), "Customer id of {$name}");
                }
            }
        }, HolderKind::InactiveCustomer, HolderKind::Supplier);
    }

    #[Test]
    public function a_customer_saved_with_its_answer_lost_is_found_again(): void
    {
        $sync = $this->customerSync();

        $this->checkHistories(static function (array $names, array $steps) use ($sync): void {
            $company = new QuickBooksCompany();
            $history = new CompanyHistory($sync, $company, $names, static function (): void {});
            $history->play($steps);
            $newName = "New {$names[0]}";

            $lost = $history->sync([$newName, ...$names], new PlannedFault(CallFault::TimedOutSaved, PlannedFault::FIRST_CREATE));
            $saved = $company->holderOf($newName);
            $next = $history->sync([...$names, Casing::Upper->of($newName)], PlannedFault::none());

            self::assertFalse($lost->finished());
            self::assertSame($saved->id ?? 'nobody', $next->customerIdOf($newName));
            self::assertSame(0, $next->createsOf($newName));
        });
    }

    /**
     * @param Closure(SyncRun, QuickBooksCompany): void $rule
     * @param HolderKind ...$firstHolders who has the first names before the history starts
     */
    private function checkEachSync(Closure $rule, HolderKind ...$firstHolders): void
    {
        $sync = $this->customerSync();

        $this->checkHistories(static function (array $names, array $steps) use ($sync, $rule, $firstHolders): void {
            $company = new QuickBooksCompany();
            foreach ($names as $index => $name) {
                if (isset($firstHolders[$index])) {
                    $company->add($name, $firstHolders[$index]);
                }
            }

            $history = new CompanyHistory($sync, $company, $names, $rule);
            $history->play($steps);
            $history->sync($names, PlannedFault::none());
        });
    }

    /**
     * @param Closure(non-empty-list<string>, list<int>): void $rule given the names and the steps of a history
     */
    private function checkHistories(Closure $rule): void
    {
        $this->property(
            static function (array $codes) use ($rule): void {
                /** @var array{non-empty-list<int>, non-empty-list<int>, list<int>} $codes */
                [$pieceCodes, $nameCodes, $steps] = $codes;
                $rule(CodedText::names($pieceCodes, $nameCodes), $steps);
            },
            new OneAtATime(
                OneAtATime::times(self::SHARED_PIECES, WholeNumber::between(0, CodedText::highestPiece())),
                OneAtATime::times(CompanyHistory::NAMES, WholeNumber::between(0, CodedText::highestOf(self::SHARED_PIECES))),
                OneAtATime::times(self::STEPS, WholeNumber::between(0, CompanyHistory::LAST_STEP)),
            ),
        );
    }

    /**
     * @return Closure(SyncRun, QuickBooksCompany): void
     */
    private static function assertFailsAs(CustomerFailureKind $failure, HolderKind $kind): Closure
    {
        return static function (SyncRun $run) use ($failure, $kind): void {
            foreach ($run->finished() ? $run->names : [] as $name) {
                if ($run->atLookup->holderOf($name)?->kind === $kind) {
                    self::assertSame($failure, $run->resolutionOf($name)?->failure, "Failure of {$name}");
                    self::assertNull($run->customerIdOf($name), "Customer id of {$name}");
                }
            }
        };
    }

    private function customerSync(): CustomerSync
    {
        $logger = new NullLogger();
        $curl = new CompanyCurl();
        $noCallLimit = [new QuickBooksRateLimitBucket('batch-minute', 60, 40, batchOnly: true)];

        return new CustomerSync(
            new QuickBooksCustomerProvisioner(
                new QuickBooksTransport(
                    self::dataServicesOn($curl),
                    new QuickBooksRateLimiter(self::createStub(RedisFactory::class), 'realm', $logger, $noCallLimit),
                    new TransientLogThrottle(self::createConfiguredStub(CacheManager::class, ['store' => new Repository(new ArrayStore())]), $logger),
                    $logger,
                ),
                $logger,
            ),
            $curl,
        );
    }

    /**
     * The real factory's sessions, with their curl handle swapped for the simulated company's.
     */
    private static function dataServicesOn(CompanyCurl $curl): QuickBooksDataServiceFactory
    {
        $real = new QuickBooksDataServiceFactory(new QuickBooksConfig(
            environment: QuickBooksEnvironment::Sandbox,
            clientId: 'client',
            clientSecret: 'secret',
            redirectUri: 'https://example.test/callback',
            realmId: '91',
        ));

        return self::standInFor(
            QuickBooksDataServiceFactory::class,
            'create',
            static function (ApiKeyToken $token, int $timeoutSeconds) use ($real, $curl): QuickBooksDataServiceSession {
                $dataService = $real->create($token, $timeoutSeconds)->dataService;
                $httpClient = new QuickBooksCurlHttpClient($timeoutSeconds, $curl);
                QuickBooksRestHandlerSeam::install($dataService, $httpClient);
                $dataService->disableLog();

                return new QuickBooksDataServiceSession($dataService, $httpClient);
            },
        );
    }

    /**
     * intentional: generic, because PHPStan knows the factory as final and allows no stub of it.
     *
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private static function standInFor(string $class, string $method, Closure $answer): object
    {
        $stub = self::createStub($class);
        $stub->method($method)->willReturnCallback($answer);

        return $stub;
    }
}
