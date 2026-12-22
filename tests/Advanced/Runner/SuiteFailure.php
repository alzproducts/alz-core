<?php

declare(strict_types=1);

namespace Tests\Advanced\Runner;

final readonly class SuiteFailure
{
    public function __construct(
        public string $key,
        public string $message,
        public ReplayStatus $replay,
        public string $replayReason = '',
        public ?PropertyResult $property = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(string $suiteId): array
    {
        $property = $this->property === null ? [] : [
            'test' => $this->property->name,
            'seed' => $this->property->seed,
            'cases' => $this->property->cases,
            ...($this->property->input === null ? [] : ['input' => $this->property->input]),
        ];

        return [
            'key' => $this->key,
            'suite' => $suiteId,
            ...$property,
            'message' => $this->message,
            'replay' => ['status' => $this->replay->value, ...($this->replayReason === '' ? [] : ['reason' => $this->replayReason])],
        ];
    }
}
