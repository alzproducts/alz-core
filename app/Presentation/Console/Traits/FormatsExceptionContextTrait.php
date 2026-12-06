<?php

declare(strict_types=1);

namespace App\Presentation\Console\Traits;

use App\Domain\Exceptions\Contracts\ContextualExceptionInterface;
use Throwable;

trait FormatsExceptionContextTrait
{
    protected static function formatError(Throwable $e): string
    {
        $message = $e->getMessage();

        if ($e instanceof ContextualExceptionInterface) {
            $ctx = $e->context();

            if ($ctx !== []) {
                $message .= ' — ' . \json_encode($ctx);
            }
        }

        return $message;
    }
}
