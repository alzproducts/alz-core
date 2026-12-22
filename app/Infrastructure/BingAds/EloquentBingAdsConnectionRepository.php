<?php

declare(strict_types=1);

namespace App\Infrastructure\BingAds;

use App\Application\BingAds\Results\BingAdsConnectionDTO;
use App\Application\Contracts\Access\ApiKeyCipherInterface;
use App\Application\Contracts\BingAds\BingAdsConnectionRepositoryInterface;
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
        private string $environment,
    ) {}

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws CorruptApiKeyException
     */
    public function find(): ?BingAdsConnectionDTO
    {
        $model = $this->eloquentGateway->firstWhereAll(BingAdsConnectionModel::class, $this->scope());

        if ($model === null) {
            return null;
        }

        return new BingAdsConnectionDTO(
            refreshToken: $this->cipher->decrypt($model->encrypted_refresh_token),
            seedTokenSha256: $model->seed_token_sha256,
        );
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws KeyEncryptionFailedException
     */
    public function save(BingAdsConnectionDTO $connection): void
    {
        $this->eloquentGateway->upsertOne(
            modelClass: BingAdsConnectionModel::class,
            attributes: [
                ...$this->scope(),
                'encrypted_refresh_token' => $this->cipher->encrypt($connection->refreshToken),
                'seed_token_sha256' => $connection->seedTokenSha256,
            ],
            uniqueBy: ['environment'],
        );
    }

    /**
     * @return array{environment: string}
     */
    private function scope(): array
    {
        return ['environment' => $this->environment];
    }
}
