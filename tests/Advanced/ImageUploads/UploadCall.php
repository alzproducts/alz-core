<?php

declare(strict_types=1);

namespace Tests\Advanced\ImageUploads;

use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\DatabaseUnavailableException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Infrastructure\StorageOperationFailedException;
use Throwable;

/**
 * The calls of an upload that can go wrong.
 */
enum UploadCall: string
{
    case ReadProduct = 'ShopWired product read';

    case AddImage = 'ShopWired add';

    case DownloadImage = 'ShopWired image download';

    case DeleteImage = 'ShopWired delete';

    case UpdateImage = 'ShopWired update';

    case MakeLink = 'shop copy link';

    case SaveAttempt = 'save of the attempt';

    case SaveNewId = 'save of the new ID';

    case SaveLive = 'save of the live version';

    /**
     * @return non-empty-list<CallFault>
     */
    public function possibleFaults(): array
    {
        return match ($this) {
            self::ReadProduct => [CallFault::Unavailable, CallFault::UnreadableAnswer, CallFault::Refused, CallFault::LoginExpired, CallFault::DiedBefore],
            self::DownloadImage => [CallFault::Unavailable, CallFault::UnreadableAnswer, CallFault::DiedBefore],
            self::AddImage => CallFault::cases(),
            self::DeleteImage, self::UpdateImage => [
                CallFault::Unavailable, CallFault::AnswerLost, CallFault::Refused, CallFault::LoginExpired, CallFault::DiedBefore, CallFault::DiedAfter,
            ],
            self::MakeLink => [CallFault::Unavailable, CallFault::DiedBefore],
            self::SaveAttempt, self::SaveNewId, self::SaveLive => [CallFault::Unavailable, CallFault::DiedBefore, CallFault::DiedAfter],
        };
    }

    public function failure(CallFault $fault): Throwable
    {
        return match ($fault) {
            CallFault::Unavailable, CallFault::AnswerLost => match ($this) {
                self::MakeLink => new StorageOperationFailedException($this->value, 'shop copy', $fault->value),
                self::SaveAttempt, self::SaveNewId, self::SaveLive => new DatabaseUnavailableException(),
                self::ReadProduct, self::AddImage, self::DownloadImage, self::DeleteImage, self::UpdateImage => new ExternalServiceUnavailableException($this->value),
            },
            CallFault::UnreadableAnswer => new InvalidApiResponseException($this->value),
            CallFault::Refused => new InvalidApiRequestException($this->value),
            CallFault::LoginExpired => new AuthenticationExpiredException($this->value),
            CallFault::DiedBefore, CallFault::DiedAfter => new WorkerDiedError($this->value),
        };
    }
}
