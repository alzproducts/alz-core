<?php

declare(strict_types=1);

namespace App\Application\Shopwired\PricingUpdate\UseCases;

use App\Application\Catalog\RetailPricing\UseCases\UpdateProductRetailPricesUseCase;
use App\Application\Shopwired\PricingUpdate\Results\FailedPriceUpdateResult;
use App\Application\Shopwired\PricingUpdate\Results\PriceUpdateResult;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Catalog\Product\Commands\UpdatePriceCommand;
use App\Domain\Catalog\Product\Commands\UpdateRetailPriceCommand;
use App\Domain\Catalog\Product\ValueObjects\SaleSettings;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Data\MissingRequiredDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Exceptions\ValidationFailedException;
use App\Domain\ValueObjects\IntId;
use Psr\Log\LoggerInterface;

final readonly class UpdateProductPricesUseCase
{
    public function __construct(
        private UpdateProductSellingPricesUseCase $sellingPricesUseCase,
        private UpdateProductRetailPricesUseCase $retailPricesUseCase,
        private LoggerInterface $logger,
    ) {}

    /**
     * @param list<UpdatePriceCommand> $skuUpdates
     *
     * @throws ResourceNotFoundException
     * @throws InvalidApiResponseException
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws RecordNotFoundException
     * @throws InvalidCustomFieldValueException
     * @throws ValidationFailedException
     * @throws MissingRequiredDataException
     */
    public function execute(
        IntId $productId,
        array $skuUpdates,
        ?SaleSettings $saleSettings = null,
    ): PriceUpdateResult {
        $this->logger->info('Starting price update orchestration', [
            'product_id' => $productId->value, 'command_count' => \count($skuUpdates),
        ]);

        [$sellingCommands, $rrpCommands] = self::partitionCommands($skuUpdates);
        $result = PriceUpdateResult::merge(
            $sellingCommands !== [] ? $this->sellingPricesUseCase->execute($sellingCommands, $saleSettings) : null,
            $rrpCommands !== [] ? $this->executeRetailPrices($productId, $rrpCommands) : null,
        )->withTotal(\count($skuUpdates));

        $this->logger->info('Price update orchestration completed', [
            'product_id' => $productId->value, 'selling_commands' => \count($sellingCommands),
            'rrp_commands' => \count($rrpCommands), 'succeeded' => $result->succeeded,
        ]);
        return $result;
    }

    /**
     * @param list<UpdateRetailPriceCommand> $commands
     */
    private function executeRetailPrices(IntId $productId, array $commands): PriceUpdateResult
    {
        try {
            return $this->retailPricesUseCase->execute($productId, $commands);
        } catch (DatabaseOperationFailedException|DuplicateRecordException|ExternalServiceUnavailableException $e) {
            $this->logger->error('Retail price bulk upsert failed', [
                'product_id' => $productId->value, 'rrp_commands' => \count($commands), 'exception' => $e->getMessage(),
            ]);
            return new PriceUpdateResult(
                total: \count($commands),
                succeeded: 0,
                permanentFailures: \array_map(
                    static fn(UpdateRetailPriceCommand $cmd): FailedPriceUpdateResult => new FailedPriceUpdateResult(
                        sku: $cmd->sku,
                        error: $e->getMessage(),
                    ),
                    $commands,
                ),
            );
        }
    }

    /**
     * @param list<UpdatePriceCommand> $commands
     *
     * @return array{list<UpdatePriceCommand>, list<UpdateRetailPriceCommand>}
     */
    private static function partitionCommands(array $commands): array
    {
        $selling = [];
        $rrp = [];

        foreach ($commands as $command) {
            if ($command->price !== null || $command->salePrice !== null) {
                $selling[] = $command;
            }
            if ($command->rrp !== null) {
                $rrp[] = new UpdateRetailPriceCommand(sku: $command->sku, rrp: $command->rrp);
            }
        }

        return [$selling, $rrp];
    }
}
