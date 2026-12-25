<?php

declare(strict_types=1);

namespace Tests\Advanced\OrderSync;

/**
 * What goes wrong at one QuickBooks or database call of a run.
 */
enum WorkerFailure: string
{
    case Unavailable = 'the service is down';
    case Refused = 'the call is refused';
    case TokenRejected = 'the access token is rejected';
    case CallLost = 'the call is lost on the way, with no reply';
    case ReplyLost = 'the call lands, but its reply is lost';
    case ReplyUnreadable = 'the call lands, but its reply is unreadable';
    case DiesBefore = 'the worker dies before the call';
    case DiesAfter = 'the call lands and the worker dies';
    case LandsLate = 'the call times out and lands late';
    case ThrowsAndLandsLate = 'the call breaks off with an error and lands late';
    case DiesAndLandsLate = 'the worker dies and the call lands late';

    /**
     * @return list<self>
     */
    public static function withoutLatePosts(): array
    {
        return \array_values(\array_filter(self::cases(), static fn(self $failure): bool => ! $failure->landsLate()));
    }

    public function landsLate(): bool
    {
        return \in_array($this, [self::LandsLate, self::ThrowsAndLandsLate, self::DiesAndLandsLate], true);
    }

    public function landsOnTime(): bool
    {
        return \in_array($this, [self::ReplyLost, self::ReplyUnreadable, self::DiesAfter], true);
    }

    public function stopsBeforeSending(): bool
    {
        return \in_array($this, [self::Unavailable, self::TokenRejected, self::DiesBefore], true);
    }

    /**
     * No order of the batch gets an outcome of its own.
     */
    public function breaksOffAfterSending(): bool
    {
        return \in_array($this, [self::ReplyUnreadable, self::ThrowsAndLandsLate, self::DiesAfter, self::DiesAndLandsLate], true);
    }

    public function killsWorker(): bool
    {
        return \in_array($this, [self::DiesBefore, self::DiesAfter, self::DiesAndLandsLate], true);
    }
}
