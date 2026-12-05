<?php

declare(strict_types=1);

namespace App\Infrastructure\HelpScout\Support;

use HelpScout\Api\Http\Hal\VndError;

final readonly class VndErrorFormatter
{
    /**
     * @return array{message: string, path: ?string, errors: list<array{message: string, path: ?string}>}
     */
    public static function toLogContext(VndError $error): array
    {
        $errors = [];
        foreach ($error->getErrors() as $err) {
            $errors[] = [
                'message' => $err->getMessage(),
                'path' => $err->getPath(),
            ];
        }

        return [
            'message' => $error->getMessage(),
            'path' => $error->getPath(),
            'errors' => $errors,
        ];
    }

    public static function toMessage(VndError $error): string
    {
        $message = $error->getMessage();
        if ($message === '') {
            $message = 'Validation failed';
        }

        $fieldErrors = $error->getErrors();
        if ($fieldErrors === []) {
            return $message;
        }

        $details = [];
        foreach ($fieldErrors as $err) {
            $path = $err->getPath();
            $errMessage = $err->getMessage();
            $details[] = ($path === null || $path === '' ? 'unknown' : $path) . ': ' . ($errMessage !== '' ? $errMessage : 'invalid');
        }

        return $message . ' [' . \implode('; ', $details) . ']';
    }
}
