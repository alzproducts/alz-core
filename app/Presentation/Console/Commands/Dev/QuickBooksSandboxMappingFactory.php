<?php

declare(strict_types=1);

namespace App\Presentation\Console\Commands\Dev;

use App\Application\Contracts\QuickBooks\QuickBooksMappingRepositoryInterface;
use App\Application\QuickBooks\Mappings\DTOs\MappingCandidateDTO;
use App\Application\QuickBooks\Mappings\DTOs\MappingDTO;
use App\Application\QuickBooks\Mappings\Services\MappingCandidateService;
use App\Application\QuickBooks\Mappings\UseCases\ListUnresolvedMappingsUseCase;
use App\Application\QuickBooks\Mappings\UseCases\RecordMappingPickUseCase;
use App\Application\QuickBooks\OrderSync\Enums\MappingKey;
use App\Application\QuickBooks\Services\QuickBooksTokenService;
use App\Domain\Exceptions\AbstractDomainException;
use App\Domain\Exceptions\Api\UnexpectedApiResultException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\QuickBooks\Exceptions\QuickBooksFaultException;
use App\Domain\Shared\ValueObjects\Deadline;
use App\Infrastructure\QuickBooks\QuickBooksCall;
use App\Infrastructure\QuickBooks\QuickBooksCallSpec;
use App\Infrastructure\QuickBooks\QuickBooksTransport;
use DateTimeImmutable;
use QuickBooksOnline\API\Data\IPPIntuitEntity;

final readonly class QuickBooksSandboxMappingFactory
{
    private const int CALL_SECONDS = 60;

    public function __construct(
        private ListUnresolvedMappingsUseCase $unresolved,
        private RecordMappingPickUseCase $record,
        private MappingCandidateService $candidates,
        private QuickBooksMappingRepositoryInterface $mappings,
        private QuickBooksTransport $transport,
        private QuickBooksTokenService $tokens,
    ) {}

    /**
     * @return list<array{MappingKey, string}>
     *
     * @throws AbstractDomainException
     * @throws DatabaseExceptionInterface
     */
    public function resolveAll(): array
    {
        $left = $this->withoutRow();
        $candidates = [];
        foreach ($this->unresolved->execute() as $key) {
            $entity = $key->entity();
            $candidates[$entity->value] ??= $this->candidates->candidates($entity, Deadline::after(new DateTimeImmutable(), self::CALL_SECONDS));
            $target = $this->targetOrReasonLeft($key, $candidates[$entity->value]);
            if (\is_string($target)) {
                $left[] = [$key, $target];
            } else {
                $this->record->execute($key, $target);
            }
        }

        return $left;
    }

    /**
     * @return list<array{MappingKey, string}>
     *
     * @throws AbstractDomainException
     * @throws DatabaseExceptionInterface
     */
    public function pending(): array
    {
        $unresolved = \array_map(static fn(MappingKey $key): array => [$key, 'unresolved'], $this->unresolved->execute());

        return [...$this->withoutRow(), ...$unresolved];
    }

    /**
     * @param list<MappingCandidateDTO> $candidates active and inactive, as an inactive entity still holds its name
     *
     * @return MappingCandidateDTO|string
     *
     * @throws AbstractDomainException
     * @throws DatabaseExceptionInterface
     */
    private function targetOrReasonLeft(MappingKey $key, array $candidates): MappingCandidateDTO|string
    {
        $name = QuickBooksSandboxMapper::nameFor($key);
        $matches = \array_filter($candidates, static fn(MappingCandidateDTO $candidate): bool => $candidate->name === $name);
        $active = \array_values(\array_filter($matches, static fn(MappingCandidateDTO $candidate): bool => $candidate->active));

        return match (true) {
            \count($active) === 1 => $active[0],
            $active !== [] => "several active matches for \"{$name}\"",
            $matches !== [] => "the match for \"{$name}\" is inactive",
            QuickBooksSandboxMapper::isMatchOnly($key) => "no active match for \"{$name}\"",
            default => $this->createdOrReasonLeft($key, $name),
        };
    }

    /**
     * @throws AbstractDomainException
     * @throws DatabaseExceptionInterface
     */
    private function createdOrReasonLeft(MappingKey $key, string $name): MappingCandidateDTO|string
    {
        try {
            $created = $this->transport->add(
                $this->tokens->accessToken(),
                QuickBooksSandboxMapper::mappingEntity($key->entity(), $name),
                IPPIntuitEntity::class,
                new QuickBooksCallSpec(QuickBooksCall::Other, Deadline::after(new DateTimeImmutable(), self::CALL_SECONDS)),
            );
        } catch (QuickBooksFaultException $e) {
            return 'QuickBooks refused the create: ' . QuickBooksSandboxMapper::faultText($e->fault);
        }

        $id = QuickBooksSandboxRowParser::text($created, 'Id')
            ?? throw new UnexpectedApiResultException('QuickBooks', 'Created entity id blank');

        return new MappingCandidateDTO($id, $name, true);
    }

    /**
     * @return list<array{MappingKey, string}>
     *
     * @throws AbstractDomainException
     * @throws DatabaseExceptionInterface
     */
    private function withoutRow(): array
    {
        $stored = \array_map(static fn(MappingDTO $row): MappingKey => $row->key, $this->mappings->all());
        $missing = \array_filter(MappingKey::cases(), static fn(MappingKey $key): bool => !\in_array($key, $stored, true));

        return \array_map(
            static fn(MappingKey $key): array => [$key, 'it has no row in quickbooks.mappings'],
            \array_values($missing),
        );
    }
}
