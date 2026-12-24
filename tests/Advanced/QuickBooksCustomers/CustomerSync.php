<?php

declare(strict_types=1);

namespace Tests\Advanced\QuickBooksCustomers;

use App\Application\QuickBooks\OrderSync\DTOs\CustomerDraftDTO;
use App\Domain\Access\ValueObjects\ApiKeyToken;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Shared\ValueObjects\Deadline;
use App\Infrastructure\QuickBooks\QuickBooksCustomerProvisioner;
use DateTimeImmutable;

/**
 * Runs the real provisioner on a simulated company.
 */
final readonly class CustomerSync
{
    private const int PLENTY_OF_SECONDS = 3600;

    public function __construct(
        private QuickBooksCustomerProvisioner $provisioner,
        private CompanyCurl $curl,
    ) {}

    /**
     * @param list<CustomerDraftDTO> $drafts
     */
    public function run(QuickBooksCompany $company, array $drafts, PlannedFault $plannedFault): SyncRun
    {
        $atLookup = clone $company;
        $api = new CompanyApi($company, $plannedFault);
        $this->curl->connect($api);

        try {
            $result = $this->provisioner->findOrCreate(
                new ApiKeyToken('token'),
                $drafts,
                Deadline::after(new DateTimeImmutable(), self::PLENTY_OF_SECONDS),
            );
        } catch (ExternalServiceUnavailableException $unavailable) {
            if (! $plannedFault->fault->endsTheSync()) {
                throw $unavailable;
            }
            $result = null;
        }

        return new SyncRun(
            \array_map(static fn(CustomerDraftDTO $draft): string => $draft->displayName, $drafts),
            $atLookup,
            $api->createdNames(),
            $result,
        );
    }
}
