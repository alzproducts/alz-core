<?php

declare(strict_types=1);

namespace App\Application\Shopwired\UseCases;

use App\Application\Contracts\Shopwired\ProductIdentifierResolverInterface;
use App\Application\Contracts\Shopwired\ProductUpdateClientInterface;
use App\Domain\Catalog\Product\Commands\SetFreeDeliveryCommand;
use App\Domain\Catalog\Product\Exceptions\ProductIdentifierResolutionException;
use App\Domain\Exceptions\Api\PermanentApiFailure;
use App\Domain\Exceptions\Api\TransientApiFailure;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use Psr\Log\LoggerInterface;

final readonly class SetProductFreeDeliveryUseCase
{
    private const string CUSTOM_FIELD_NAME = 'free_delivery';

    public function __construct(
        private ProductIdentifierResolverInterface $resolver,
        private ProductUpdateClientInterface $updateClient,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws ProductIdentifierResolutionException
     * @throws PermanentApiFailure
     * @throws TransientApiFailure
     * @throws DatabaseOperationFailedException
     */
    public function execute(SetFreeDeliveryCommand $command): void
    {
        $this->logger->info('Setting product free delivery', [
            'identifier' => $command->identifier,
            'free_delivery_type' => $command->freeDeliveryType->value,
        ]);

        $productId = $this->resolver->resolveToParentProductId($command->identifier);

        $this->updateClient->updateCustomFields($productId, [
            self::CUSTOM_FIELD_NAME => $command->freeDeliveryType->toStringOrEmpty(),
        ]);
    }
}
