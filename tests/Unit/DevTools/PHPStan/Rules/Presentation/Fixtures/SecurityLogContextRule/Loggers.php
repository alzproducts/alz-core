<?php

declare(strict_types=1);

namespace App\Presentation\Http\RuleFixture;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

final readonly class SecurityLogger
{
    public function complete(Request $request): void
    {
        Log::channel('security')->warning('Rejected', ['event' => 'auth.rejected', 'path' => $request->path(), 'ip' => $request->ip()]);
    }

    public function incomplete(): void
    {
        Log::channel('security')->warning('Rejected', ['event' => 'auth.rejected']); // error
    }

    public function missingEvent(Request $request): void
    {
        Log::channel('security')->warning('Rejected', ['path' => $request->path(), 'ip' => $request->ip()]); // error
    }

    public function otherChannel(): void
    {
        Log::channel('stack')->warning('Rejected', ['event' => 'auth.rejected']);
    }
}
