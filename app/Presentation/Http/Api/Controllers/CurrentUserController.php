<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\Controllers;

use App\Domain\Access\ValueObjects\AuthenticatedUser;
use Illuminate\Http\JsonResponse;

final readonly class CurrentUserController
{
    public function __invoke(AuthenticatedUser $user): JsonResponse
    {
        return new JsonResponse([
            'user_id' => $user->id,
            'email' => $user->email,
        ]);
    }
}
