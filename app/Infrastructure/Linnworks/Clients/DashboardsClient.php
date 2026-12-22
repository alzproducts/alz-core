<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Clients;

use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Infrastructure\Linnworks\Contracts\LinnworksQueryInterface;
use App\Infrastructure\Linnworks\Contracts\LinnworksTransportInterface;
use App\Infrastructure\Linnworks\Responses\SqlQueryResponse;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;
use Spatie\LaravelData\Exceptions\CannotCreateData;

/**
 * @internal
 */
final readonly class DashboardsClient
{
    private const string ENDPOINT = '/api/Dashboards/ExecuteCustomScriptQuery';

    private const string SERVICE_NAME = 'Linnworks';

    public function __construct(
        private LinnworksTransportInterface $transport,
    ) {}

    /**
     * @template TResult
     *
     * @param LinnworksQueryInterface<TResult> $query
     *
     * @return TResult
     *
     * @throws InvalidApiResponseException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     */
    public function execute(LinnworksQueryInterface $query): mixed
    {
        $sql = $query->buildSql();
        $response = $this->transport->post(self::ENDPOINT, ['Script' => $sql]);
        $dto = self::parseSqlQueryResponse($response);
        self::assertNotError($dto, $sql, $response);

        return $query->mapResponse($dto);
    }

    /**
     * @throws InvalidApiResponseException
     */
    private static function parseSqlQueryResponse(Response $response): SqlQueryResponse
    {
        try {
            return SqlQueryResponse::from($response->json());
        } catch (CannotCreateData $e) {
            Log::critical('Linnworks SQL query response validation failed', [
                'error' => $e->getMessage(),
                'response_type' => \get_debug_type($response->json()),
            ]);

            throw new InvalidApiResponseException(
                self::SERVICE_NAME,
                'SQL query response malformed',
                $e,
            );
        }
    }

    /**
     * @throws InvalidApiResponseException
     */
    private static function assertNotError(SqlQueryResponse $dto, string $sql, Response $response): void
    {
        if (!$dto->isError) {
            return;
        }

        $message = $response->json('ErrorMessage');

        Log::error('Linnworks SQL query returned error', [
            'sql' => $sql,
            'response_message' => \is_string($message) ? $message : 'No message provided',
        ]);

        throw new InvalidApiResponseException(
            self::SERVICE_NAME,
            'SQL query returned error',
        );
    }
}
