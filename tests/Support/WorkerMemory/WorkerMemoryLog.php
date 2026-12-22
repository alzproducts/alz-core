<?php

declare(strict_types=1);

namespace Tests\Support\WorkerMemory;

use RuntimeException;

final class WorkerMemoryLog
{
    private int $files = 0;

    private function __construct(
        private readonly string $path,
        private readonly string $token,
        private readonly int $pid,
    ) {}

    public static function open(string $directory): self
    {
        if (! \is_dir($directory) && ! \mkdir($directory, 0o777, true) && ! \is_dir($directory)) {
            throw new RuntimeException("Cannot create the worker memory directory {$directory}");
        }

        $pid = \getmypid();
        $token = \getenv('TEST_TOKEN');

        return new self(
            \mb_rtrim($directory, '/') . "/worker-{$pid}.jsonl",
            $token === false || $token === '' ? '-' : $token,
            $pid === false ? 0 : $pid,
        );
    }

    public function recordStart(): void
    {
        $this->write(['event' => 'start', 'usage' => \memory_get_usage(true), 'peak' => \memory_get_peak_usage(true)]);
    }

    public function recordTestFile(string $file): void
    {
        ++$this->files;
        $this->write([
            'event' => 'file',
            'file' => $file,
            'usage' => \memory_get_usage(true),
            'peak' => \memory_get_peak_usage(true),
        ]);
    }

    public function recordWorkerPeak(): void
    {
        $this->write([
            'event' => 'worker',
            'files' => $this->files,
            'peak' => \memory_get_peak_usage(true),
            'limit' => \ini_get('memory_limit'),
        ]);
    }

    /** @param array<string, int|string|false> $fields */
    private function write(array $fields): void
    {
        $line = \json_encode(['pid' => $this->pid, 'token' => $this->token] + $fields, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        \file_put_contents($this->path, $line . "\n", FILE_APPEND | LOCK_EX);
    }
}
