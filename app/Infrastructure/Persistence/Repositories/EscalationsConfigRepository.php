<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Repositories;

use App\Application\Contracts\EscalationsConfigRepositoryInterface;
use App\Domain\CustomerService\ValueObjects\EscalationsConfig;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Data\MalformedStoredDataException;
use App\Domain\Exceptions\Infrastructure\ConfigurationNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Infrastructure\Database\DatabaseGateway;
use App\Infrastructure\Persistence\Responses\EscalationsSettingsResponse;
use JsonException;

final readonly class EscalationsConfigRepository implements EscalationsConfigRepositoryInterface
{
    private const string TABLE = 'config.dashboard';

    private const string CONFIG_NAME = 'hs_escalations';

    public function __construct(
        private DatabaseGateway $gateway,
    ) {}

    /**
     * @throws ConfigurationNotFoundException
     * @throws MalformedStoredDataException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     *
     * @noinspection UnknownColumnInspection
     */
    public function get(): EscalationsConfig
    {
        $settingsJson = $this->gateway->query(
            fn(): mixed => $this->gateway->connection()->table(self::TABLE)
                ->where('table_name', self::CONFIG_NAME)
                ->where('enabled', true)
                ->value('settings'),
        );

        if (!\is_string($settingsJson)) {
            throw new ConfigurationNotFoundException(self::CONFIG_NAME);
        }

        try {
            return EscalationsSettingsResponse::fromJson($settingsJson)->toDomain();
        } catch (JsonException $e) {
            throw new MalformedStoredDataException(self::TABLE, 'escalations settings are not valid JSON', $e);
        }
    }
}
