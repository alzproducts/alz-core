<?php

declare(strict_types=1);

namespace App\Application\Contracts\Conversion\CallTracking;

use App\Domain\Conversion\CallTracking\ValueObjects\CallTrackingCall;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;

interface CallTrackingCallRepositoryInterface
{
    /**
     * @return bool False when the call SID was already saved
     *
     * @throws DatabaseExceptionInterface
     */
    public function saveOrIgnore(CallTrackingCall $call): bool;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function isFullyProcessed(string $callSid): bool;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function setHelpScoutConversationIdByCallSid(string $callSid, IntId $conversationId): void;

    /**
     * @throws RecordNotFoundException
     * @throws DatabaseExceptionInterface
     */
    public function findById(Uuid $id): CallTrackingCall;
}
