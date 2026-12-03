<?php

declare(strict_types=1);

namespace App\Presentation\Console\Commands;

use App\Application\Catalog\Results\ProductListFragmentDriftCheckResult;
use App\Application\Catalog\UseCases\CheckProductListFragmentDriftUseCase;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Data\InvalidEnumValueException;
use App\Domain\Exceptions\Data\MissingRequiredDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use Illuminate\Console\Command;

/**
 * Rebuilds a sample of stored GET /api/products fragments from live inputs, reports and deletes
 * each one whose fingerprint still matches but whose body differs, then deletes orphaned fragments.
 */
final class CheckProductListFragmentDriftCommand extends Command
{
    private const int SAMPLE_SIZE = 50;

    protected $signature = 'catalog:check-list-fragment-drift';

    protected $description = 'Report and delete products list fragments that drifted from their live inputs, and orphaned fragments';

    public function handle(CheckProductListFragmentDriftUseCase $useCase): int
    {
        try {
            $result = $useCase->check(self::SAMPLE_SIZE);
        } catch (DatabaseOperationFailedException|DuplicateRecordException|ExternalServiceUnavailableException|InvalidCustomFieldValueException|InvalidEnumValueException|MissingRequiredDataException $e) {
            $this->error('Product list fragment drift check failed: ' . $e->getMessage());

            return self::FAILURE;
        }

        $this->report($result);

        return self::SUCCESS;
    }

    private function report(ProductListFragmentDriftCheckResult $result): void
    {
        foreach ($result->drifted as $fragment) {
            $this->warn("Drifted fragment deleted: product {$fragment->productId}, shape {$fragment->shape}");
        }

        $this->info(\sprintf('Checked %d fragments: %d drifted, %d orphans deleted', $result->checked, \count($result->drifted), $result->orphansDeleted));
    }
}
