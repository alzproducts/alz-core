<?php

declare(strict_types=1);

namespace App\Infrastructure\BingAds;

use App\Application\Contracts\Access\ApiKeyCipherInterface;
use App\Application\Contracts\BingAds\BingAdsConnectionRepositoryInterface;
use App\Domain\BingAds\ValueObjects\BingAdsConnection;
use App\Domain\Exceptions\Api\CorruptApiKeyException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\KeyEncryptionFailedException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Infrastructure\Persistence\EloquentGateway;
use App\Infrastructure\Persistence\Models\BingAds\BingAdsConnectionModel;

final readonly class EloquentBingAdsConnectionRepository implements BingAdsConnectionRepositoryInterface
{
    public function __construct(
        private EloquentGateway $eloquentGateway,
        private ApiKeyCipherInterface $cipher,
        private BingAdsConfig $config,
    ) {}

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws CorruptApiKeyException
     */
    public function findForSeed(string $seedTokenHash): ?BingAdsConnection
    {
        $model = $this->eloquentGateway->firstWhereAll(
            BingAdsConnectionModel::class,
            [...$this->scope(), 'seed_token_hash' => $seedTokenHash],
        );

        if ($model === null) {
            return null;
        }

        return new BingAdsConnection(
            refreshToken: $this->cipher->decrypt($model->encrypted_refresh_token),
            seedTokenHash: $model->seed_token_hash,
        );
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws KeyEncryptionFailedException
     */
    public function save(BingAdsConnection $connection): void
    {
        $this->eloquentGateway->upsertOne(
            modelClass: BingAdsConnectionModel::class,
            attributes: [
                ...$this->scope(),
                'encrypted_refresh_token' => $this->cipher->encrypt($connection->refreshToken),
                'seed_token_hash' => $connection->seedTokenHash,
            ],
            uniqueBy: ['environment'],
        );
    }

    /**
     * @return array{environment: string}
     */
    private function scope(): array
    {
        return ['environment' => $this->config->environment];
    }
}
