<?php

declare(strict_types=1);

namespace App\Application\Catalog\Services;

use App\Application\Contracts\Shopwired\ShopwiredSyncDispatcherInterface;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use Closure;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class CustomFieldStalenessRecoveryService
{
    public function __construct(
        private ShopwiredSyncDispatcherInterface $dispatcher,
        private LoggerInterface $logger,
    ) {}

    /**
     * @template T
     *
     * @param-immediately-invoked-callable $work
     *
     * @param Closure(): T $work
     *
     * @return T
     *
     * @throws InvalidCustomFieldValueException
     */
    public function withRecovery(Closure $work): mixed
    {
        try {
            return $work();
        } catch (InvalidCustomFieldValueException $e) {
            $this->logger->warning('Custom field staleness detected — dispatching definitions resync', $e->context());

            try {
                $this->dispatcher->dispatchCustomFieldsSync();
            } catch (Throwable $dispatchError) {
                $this->logger->error('Failed to dispatch custom field staleness resync', [
                    'dispatch_error' => $dispatchError->getMessage(),
                ]);
            }

            throw $e;
        }
    }
}
