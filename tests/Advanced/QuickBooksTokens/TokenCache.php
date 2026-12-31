<?php

declare(strict_types=1);

namespace Tests\Advanced\QuickBooksTokens;

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Override;
use RuntimeException;
use UnitEnum;

/**
 * The cache behind the real CacheQuickBooksAccessTokenCache.
 */
final class TokenCache extends Repository
{
    /** The known bug that serves the old connection's token after a reconnect meets this fault with a token cached. */
    private const array FAULT_LEFT_OUT_ON_A_RECONNECT = ['COR-625' => StepFault::CacheNotWritten];

    private ?string $key = null;

    private bool $deleteFailed = false;

    public function __construct(private readonly RunningCalls $calls)
    {
        parent::__construct(new ArrayStore());
    }

    /**
     * @param array<string, mixed>|string|UnitEnum $key
     */
    #[Override]
    public function put($key, $value, $ttl = null): bool
    {
        if (! $this->isLeftOut()) {
            $this->failWhenAsked();
        }
        $this->key = \is_string($key) ? $key : null;
        $this->deleteFailed = false;

        return parent::put($key, $value, $ttl);
    }

    /**
     * @param array<string>|string|UnitEnum $key
     */
    #[Override]
    public function forget($key): bool
    {
        $this->deleteFailed = true;
        $this->failWhenAsked();
        $this->deleteFailed = false;

        return parent::forget($key);
    }

    public function holdsToken(): bool
    {
        return $this->key !== null && $this->get($this->key) !== null;
    }

    /**
     * A disconnect that worked leaves no token cached, so one found after it is a new bug and not the known one.
     */
    private function isLeftOut(): bool
    {
        $call = $this->calls->current();

        return $call->action === TokenAction::Connect
            && $call->meets(self::FAULT_LEFT_OUT_ON_A_RECONNECT['COR-625'])
            && $this->holdsToken()
            && ($call->storedRefreshToken !== null || $this->deleteFailed);
    }

    private function failWhenAsked(): void
    {
        if ($this->calls->current()->meets(StepFault::CacheNotWritten)) {
            throw new RuntimeException('Cache unreachable');
        }
    }
}
