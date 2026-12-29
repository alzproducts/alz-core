<?php

declare(strict_types=1);

namespace Tests\Advanced\QuickBooksCustomers;

use LogicException;
use Override;
use QuickBooksOnline\API\Core\HttpClients\BaseCurl;
use Webmozart\Assert\Assert;

/**
 * The SDK's curl handle, with the simulated company at the other end of the line.
 */
final class CompanyCurl extends BaseCurl
{
    private const string HEADERS = "HTTP/1.1 200 OK\r\nContent-Type: application/xml\r\n\r\n";

    private ?CompanyApi $api = null;

    /**
     * @var array<mixed>
     */
    private array $options = [];

    private ?HttpReply $reply = null;

    public function connect(CompanyApi $api): void
    {
        $this->api = $api;
    }

    #[Override]
    public function init(): void {}

    #[Override]
    public function isCurlSet(): bool
    {
        return true;
    }

    /**
     * @param array<mixed> $ary
     */
    #[Override]
    public function setupCurlOptArray(array $ary): void
    {
        $this->options = $ary;
    }

    #[Override]
    public function execute(): string
    {
        $url = $this->options[CURLOPT_URL] ?? null;
        $body = $this->options[CURLOPT_POSTFIELDS] ?? null;
        Assert::string($url);
        Assert::string($body);
        $this->reply = ($this->api ?? throw new LogicException('No company is connected'))->answer($url, $body);

        return self::HEADERS . $this->reply->body;
    }

    #[Override]
    public function errno(): int
    {
        return $this->reply?->status === 0 ? CURLE_OPERATION_TIMEOUTED : 0;
    }

    #[Override]
    public function error(): string
    {
        return $this->errno() === 0 ? '' : 'Operation timed out';
    }

    /**
     * @param mixed $type
     */
    #[Override]
    public function getInfo($type): int
    {
        return $type === CURLINFO_HEADER_SIZE ? \mb_strlen(self::HEADERS, '8bit') : ($this->reply->status ?? 0);
    }

    #[Override]
    public function close(): void {}
}
