<?php

declare(strict_types=1);

namespace App\Presentation\Http\RuleFixture;

use Illuminate\Http\Request;

final readonly class ComparingMiddleware
{
    public function handle(Request $request, string $secret): bool
    {
        $supplied = (string) $request->header('X-Signature');
        $expectedSignature = \hash_hmac('sha256', $request->getContent(), $secret);

        if (\strcmp($expectedSignature, $supplied) === 0) { // error
            return true;
        }

        if ($expectedSignature === $supplied) { // error
            return true;
        }

        if ($secret === '' || $request->method() === 'GET') {
            return false;
        }

        return \hash_equals($expectedSignature, $supplied);
    }
}

final readonly class ComparingHelper
{
    public function matches(string $expectedSignature, string $supplied): bool
    {
        return $expectedSignature === $supplied;
    }
}
