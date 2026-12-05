<?php

declare(strict_types=1);

namespace App\Infrastructure\HelpScout\Support;

use Closure;
use GuzzleHttp\Client;
use GuzzleHttp\HandlerStack;
use HelpScout\Api\Http\Authenticator;
use HelpScout\Api\Http\RestClientBuilder;
use Override;

/**
 * The parent retries every ConnectException four times, POST included, which
 * can re-create a conversation that already landed and outlast the job timeout.
 */
final class NoRetryRestClientBuilder extends RestClientBuilder
{
    /**
     * @param array<string, mixed> $config
     */
    public function __construct(array $config = [], private readonly ?Closure $transport = null)
    {
        parent::__construct($config);
    }

    #[Override]
    protected function getHandlerStack(): HandlerStack
    {
        $stack = parent::getHandlerStack();

        if ($this->transport !== null) {
            $stack->setHandler($this->transport);
        }

        return $stack;
    }

    #[Override]
    protected function getAuthenticator(mixed $tokenRefreshedCallback = null): Authenticator
    {
        $authenticator = parent::getAuthenticator($tokenRefreshedCallback);

        if ($this->transport !== null) {
            $authenticator->setClient(new Client(['handler' => HandlerStack::create($this->transport)]));
        }

        return $authenticator;
    }

    #[Override]
    protected function getRetryDecider(): callable
    {
        return static fn(): bool => false;
    }
}
