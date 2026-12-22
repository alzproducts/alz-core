<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Infrastructure\Fixtures\ModelConnection;

use Illuminate\Database\Eloquent\Model;

final class ConnectionPinnedModel extends Model
{
    // intentional: untyped like Model::$connection, so the redeclaration is legal PHP
    protected $connection = 'pgsql';
}
