<?php

declare(strict_types=1);

namespace App\Application\Mixpanel\Services;

use App\Application\Contracts\MixpanelClientInterface;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\UnexpectedApiResultException;
use App\Domain\ValueObjects\DateRange;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;

final readonly class MixpanelExistingOrderHashService
{
    private const int EXPORT_LOOKBACK_HOURS = 24;

    private const int EXPORT_CHUNK_DAYS = 7;

    public function __construct(
        private MixpanelClientInterface $mixpanel,
        private LoggerInterface $logger,
    ) {}

    /**
     * @return array<string>
     *
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     * @throws ExternalServiceUnavailableException
     * @throws UnexpectedApiResultException
     */
    public function read(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $exportFrom = $from->modify('-' . self::EXPORT_LOOKBACK_HOURS . ' hours');

        $chunks = (new DateRange($exportFrom, $to))->chunk(self::EXPORT_CHUNK_DAYS);

        if (\count($chunks) === 1) {
            return $this->mixpanel->getExistingOrderHashes($chunks[0]->from, $chunks[0]->to);
        }

        $this->logger->info('Chunking Mixpanel export query', [
            'chunks' => \count($chunks),
            'from' => $exportFrom->format('Y-m-d H:i:s'),
            'to' => $to->format('Y-m-d H:i:s'),
        ]);

        return $this->readChunks($chunks);
    }

    /**
     * @param list<DateRange> $chunks
     *
     * @return list<string>
     *
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     * @throws ExternalServiceUnavailableException
     * @throws UnexpectedApiResultException
     */
    private function readChunks(array $chunks): array
    {
        $hashSet = [];

        foreach ($chunks as $index => $chunk) {
            $chunkHashes = $this->mixpanel->getExistingOrderHashes($chunk->from, $chunk->to);

            foreach ($chunkHashes as $hash) {
                $hashSet[$hash] = true;
            }

            $this->logChunk($chunk, $index + 1, \count($chunks), \count($chunkHashes));
        }

        return \array_keys($hashSet);
    }

    private function logChunk(DateRange $chunk, int $position, int $chunkCount, int $hashCount): void
    {
        $this->logger->debug('Export chunk completed', [
            'chunk' => $position,
            'of' => $chunkCount,
            'hashes' => $hashCount,
            'from' => $chunk->from->format('Y-m-d H:i:s'),
            'to' => $chunk->to->format('Y-m-d H:i:s'),
        ]);
    }
}
