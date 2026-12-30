<?php

declare(strict_types=1);

namespace Tests\Advanced\Access;

/**
 * The faults of one token, at most one in each place so that no fault undoes another.
 */
final readonly class FaultList
{
    /**
     * @param array<string, array{TokenFault, int}> $faults each with its detail, keyed by place
     */
    private function __construct(private array $faults) {}

    public static function none(): self
    {
        return new self([]);
    }

    /**
     * @param list<TokenFault> $kinds
     * @param list<array{int, int}> $codes a number that picks a kind, and the fault's detail
     */
    public function with(array $kinds, array $codes): self
    {
        $faults = $this->faults;
        foreach ($codes as [$code, $detail]) {
            $fault = Pick::from($kinds, $code);
            $faults[$fault->place()->value] ??= [$fault, $detail];
        }

        return new self($faults);
    }

    public function has(FaultPlace $place): bool
    {
        return isset($this->faults[$place->value]);
    }

    /**
     * @param array<string, mixed> $values header fields or claims
     *
     * @return array<string, mixed>
     */
    public function change(array $values, int $keyIndex): array
    {
        foreach (\array_intersect_key($this->faults, $values) as $name => [$fault, $detail]) {
            if ($fault->leavesOut()) {
                unset($values[$name]);
            } else {
                $values[$name] = $fault->valueFor($keyIndex, $detail);
            }
        }

        return $values;
    }

    /**
     * @param array{string, string, string} $parts
     */
    public function join(array $parts): string
    {
        [$fault, $detail] = $this->faults[FaultPlace::Text->value] ?? [null, 0];

        return $fault === null ? \implode('.', $parts) : $fault->damage($parts, $detail);
    }

    public function names(): string
    {
        return \implode(', ', \array_map(static fn(array $fault): string => $fault[0]->name, $this->faults));
    }
}
