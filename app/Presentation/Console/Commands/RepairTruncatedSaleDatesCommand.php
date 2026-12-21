<?php

declare(strict_types=1);

namespace App\Presentation\Console\Commands;

use App\Application\Shopwired\SaleManagement\Results\SaleDateRepairResult;
use App\Application\Shopwired\SaleManagement\UseCases\RepairTruncatedSaleDatesUseCase;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\Exceptions\Data\MissingRequiredDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Shared\ValueObjects\DateFormat;
use Illuminate\Console\Command;

final class RepairTruncatedSaleDatesCommand extends Command
{
    protected $signature = 'shopwired:repair-sale-dates
                            {--dry-run : List the products it would repair without writing to ShopWired}';

    protected $description = 'Restore truncated sale_date_start / sale_date_end fields on on-sale products from their sale settings';

    /**
     * @throws InvalidCustomFieldValueException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws MissingRequiredDataException
     * @throws ResourceNotAvailableException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws InvalidApiResponseException
     */
    public function handle(RepairTruncatedSaleDatesUseCase $useCase): int
    {
        $dryRun = $this->option('dry-run') === true;
        $repairs = $useCase->execute($dryRun);

        $this->info($dryRun ? 'DRY RUN - Truncated sale dates found:' : 'Truncated sale dates found:');
        $this->table(
            ['Product ID', 'Field', $dryRun ? 'Would restore' : 'Restored'],
            \array_map(static fn(SaleDateRepairResult $r): array => [
                (string) $r->productId->value,
                $r->field->value,
                $r->restoredDate?->format(DateFormat::DEFAULT_DATE_FORMAT) ?? 'NOT REPAIRED: no date in sale settings',
            ], $repairs),
        );

        if ($dryRun) {
            $this->warn('Nothing written (dry run). Remove --dry-run to repair.');
        }

        return self::SUCCESS;
    }
}
