<?php

declare(strict_types=1);

namespace Tests\Support\Storage;

use Aws\CommandInterface;
use Aws\Result;
use Aws\S3\Exception\S3Exception;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Utils;
use LogicException;
use Psr\Http\Message\RequestInterface;

/**
 * An AWS SDK handler that keeps objects in memory, so a test runs the real S3 client up to the HTTP request.
 */
final class InMemoryS3Bucket
{
    /** @var array<string, string> key => bytes */
    public array $objects = [];

    public bool $refusesWrites = false;

    /** Limits refused writes to keys that start with this. */
    public string $refusedPrefix = '';

    /**
     * Points a disk at a new bucket. Call it before the disk is first used.
     */
    public static function behindDisk(string $disk): self
    {
        $bucket = new self();

        \config([
            "filesystems.disks.{$disk}.key" => 'test-key',
            "filesystems.disks.{$disk}.secret" => 'test-secret',
            "filesystems.disks.{$disk}.bucket" => 'test-bucket',
            "filesystems.disks.{$disk}.endpoint" => 'https://storage.example.test',
            "filesystems.disks.{$disk}.handler" => $bucket,
        ]);

        return $bucket;
    }

    public function __invoke(CommandInterface $command, RequestInterface $request): PromiseInterface
    {
        return match ($command->getName()) {
            'PutObject' => $this->put($command, $request),
            'GetObject' => $this->get($command, $request),
            default => throw new LogicException("{$command->getName()} is not faked."),
        };
    }

    private function put(CommandInterface $command, RequestInterface $request): PromiseInterface
    {
        $key = self::key($request);

        if ($this->refusesWrites && \str_starts_with($key, $this->refusedPrefix)) {
            return self::refuse($command, 403, 'AccessDenied');
        }

        if ($request->getHeaderLine('If-None-Match') === '*' && \array_key_exists($key, $this->objects)) {
            return self::refuse($command, 412, 'PreconditionFailed');
        }

        $this->objects[$key] = (string) $request->getBody();

        return Create::promiseFor(new Result());
    }

    private function get(CommandInterface $command, RequestInterface $request): PromiseInterface
    {
        $key = self::key($request);

        return \array_key_exists($key, $this->objects)
            ? Create::promiseFor(new Result(['Body' => Utils::streamFor($this->objects[$key])]))
            : self::refuse($command, 404, 'NoSuchKey');
    }

    private static function key(RequestInterface $request): string
    {
        return \mb_substr($request->getUri()->getPath(), \mb_strlen('/test-bucket/'));
    }

    private static function refuse(CommandInterface $command, int $status, string $code): PromiseInterface
    {
        return Create::rejectionFor(new S3Exception($code, $command, ['code' => $code, 'response' => new Response($status)]));
    }
}
