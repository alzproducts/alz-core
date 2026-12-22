<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\Api\ProductListFreshness;

use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use Illuminate\Support\Facades\DB;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Throwable;

#[CoversNothing]
final class ConcurrentWriterFreshnessTest extends ProductListFreshnessTestCase
{
    private const int READS = 20;

    private const int WRITE_INTERVAL_MICROSECONDS = 15_000;

    private const float DEADLINE_SECONDS = 180.0;

    private const string STOP = 'stop';

    private ?int $childPid = null;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $productId = $this->insertProduct(0, ['title' => self::title(0)]);
        $this->insertVariation($productId, 0, 0);
    }

    #[Override]
    protected function tearDown(): void
    {
        if ($this->childPid !== null) {
            \posix_kill($this->childPid, \SIGKILL);
            \pcntl_waitpid($this->childPid, $status);
        }

        parent::tearDown();
    }

    #[Test]
    public function concurrent_reads_never_predate_a_prior_commit_or_go_backwards(): void
    {
        $this->assertReadsStayFreshDuringWrites(writerStartDelayMicroseconds: 0);
    }

    #[Test]
    public function concurrent_reads_overlap_a_writer_that_starts_late(): void
    {
        $startedAt = \microtime(true);
        for ($i = 0; $i < self::READS; $i++) {
            $this->listedProduct(0);
        }
        $readsMicroseconds = (int) ((\microtime(true) - $startedAt) * 1_000_000);

        $this->assertReadsStayFreshDuringWrites(writerStartDelayMicroseconds: 2 * $readsMicroseconds);
    }

    private function assertReadsStayFreshDuringWrites(int $writerStartDelayMicroseconds): void
    {
        $this->warm(0);
        $repository = $this->app->make(ProductRepositoryInterface::class);
        $sockets = \stream_socket_pair(\STREAM_PF_UNIX, \STREAM_SOCK_STREAM, \STREAM_IPPROTO_IP);
        self::assertIsArray($sockets);
        [$parentSocket, $childSocket] = $sockets;

        // intentional: the child must open its own sessions, never reuse the parent's sockets
        foreach (\array_keys(DB::getConnections()) as $name) {
            DB::disconnect($name);
        }

        $pid = \pcntl_fork();
        self::assertNotSame(-1, $pid, 'fork failed');
        if ($pid === 0) {
            \fclose($parentSocket);
            self::runWriter($repository, $childSocket, $writerStartDelayMicroseconds);
        }
        $this->childPid = $pid;
        \fclose($childSocket);

        $deadline = \microtime(true) + self::DEADLINE_SECONDS;
        $this->awaitSaveAfter(0, $pid, $parentSocket, $deadline);
        $seen = $this->readWhileWriting($pid, $parentSocket, $deadline);
        $this->awaitExit($pid, $deadline);
        $this->childPid = null;

        $report = \stream_get_contents($parentSocket);
        self::assertIsString($report);
        self::assertSame(1, \preg_match('/^ok:(\d+)$/', $report, $match), "The writer child failed: {$report}");
        self::assertSame((int) $match[1], $this->listedVersion($this->listedProduct(0)), 'The list misses the last committed version');
        self::assertGreaterThan(1, \count(\array_unique($seen)), 'The reads never overlapped the writes');
    }

    /**
     * @param resource $socket
     */
    private function awaitSaveAfter(int $version, int $pid, $socket, float $deadline): void
    {
        while (self::committedVersion() <= $version) {
            $this->assertWriterRunning($pid, $socket);
            self::assertLessThan($deadline, \microtime(true), "The writer child made no save after version {$version}");
            \usleep(10_000);
        }
    }

    /**
     * @param resource $socket
     *
     * @return list<int> every listed version, in read order
     */
    private function readWhileWriting(int $pid, $socket, float $deadline): array
    {
        $seen = [];
        $previous = 0;

        while (\count($seen) < self::READS) {
            $this->assertWriterRunning($pid, $socket);
            self::assertLessThan($deadline, \microtime(true), \sprintf('Only %d of %d reads finished within %.0fs', \count($seen), self::READS, self::DEADLINE_SECONDS));

            // intentional: a save must land between the first and last read, however slow the writer is
            if (\count($seen) === self::READS - 1) {
                $this->awaitSaveAfter($seen[0], $pid, $socket, $deadline);
            }

            $floor = self::committedVersion();
            $version = $this->listedVersion($this->listedProduct(0));

            self::assertGreaterThanOrEqual($floor, $version, 'A response predates a commit made before its request began');
            self::assertGreaterThanOrEqual($previous, $version, 'A later read saw an older version');
            $seen[] = $previous = $version;
        }

        \fwrite($socket, self::STOP);

        return $seen;
    }

    /**
     * @param resource $socket
     */
    private function assertWriterRunning(int $pid, $socket): void
    {
        if (\pcntl_waitpid($pid, $status, \WNOHANG) !== 0) {
            $this->childPid = null;
            self::fail('The writer child exited before the reads finished: ' . \stream_get_contents($socket));
        }
    }

    private function awaitExit(int $pid, float $deadline): void
    {
        while (\pcntl_waitpid($pid, $status, \WNOHANG) === 0) {
            self::assertLessThan($deadline, \microtime(true), 'The writer child did not stop when told to');
            \usleep(10_000);
        }
    }

    /**
     * @param array<string, mixed> $product
     */
    private function listedVersion(array $product): int
    {
        $version = self::versionOf($product['title']);
        self::assertSame(self::price($version), (float) $product['price']);
        self::assertSame(self::price($version), (float) self::listedVariation($product, 0)['price'], 'The variation is from another version');

        return $version;
    }

    /**
     * @param resource $socket
     */
    private static function runWriter(ProductRepositoryInterface $repository, $socket, int $startDelayMicroseconds): never
    {
        try {
            DB::purge('pgsql');
            DB::reconnect('pgsql');
            \stream_set_blocking($socket, false);
            \usleep($startDelayMicroseconds);
            $deadline = \microtime(true) + self::DEADLINE_SECONDS;
            $n = 0;
            while (\fread($socket, \mb_strlen(self::STOP)) !== self::STOP) {
                if (\microtime(true) > $deadline) {
                    throw new RuntimeException("No stop signal after {$n} versions");
                }
                \usleep(self::WRITE_INTERVAL_MICROSECONDS);
                $n++;
                $repository->saveFromWebhook(
                    self::domainProduct(0, self::price($n), [self::domainVariation(0, 0, self::price($n))], self::title($n)),
                    ['variations'],
                );
            }
            \fwrite($socket, "ok:{$n}");
        } catch (Throwable $e) {
            \fwrite($socket, $e::class . ': ' . $e->getMessage());
        }

        // intentional: SIGKILL skips shutdown handlers and destructors that would tear down the parent's test state
        \posix_kill(\getmypid(), \SIGKILL);

        exit(1);
    }

    private static function committedVersion(): int
    {
        return self::versionOf(DB::table('shopwired.products')->where('external_id', self::productExternalId(0))->value('title'));
    }

    private static function title(int $version): string
    {
        return "v{$version}";
    }

    private static function price(int $version): float
    {
        return $version === 0 ? 50.0 : 100.25 + $version;
    }

    private static function versionOf(mixed $title): int
    {
        self::assertIsString($title);
        self::assertSame(1, \preg_match('/^v(\d+)$/', $title, $match), "Unexpected title {$title}");

        return (int) $match[1];
    }

    #[Override]
    protected static function idBase(): int
    {
        return 2147480800;
    }

    #[Override]
    protected static function skuPrefix(): string
    {
        return 'FRESH-CON-';
    }
}
