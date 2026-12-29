<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Database\SqlObjects;

use App\Infrastructure\Database\SqlObjects\LiveSqlObject;
use App\Infrastructure\Database\SqlObjects\LiveSqlObjects;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

trait ReadsLiveSqlObjects
{
    private function migrate(): void
    {
        Artisan::call('migrate', ['--database' => 'pgsql', '--force' => true]);
    }

    /** @return array<string, int> every covered object's oid, by name */
    private function oids(): array
    {
        $oids = \array_column($this->liveObjects(), 'oid', 'name');
        \ksort($oids);

        return $oids;
    }

    /** @return list<LiveSqlObject> dependents first */
    private function liveObjects(): array
    {
        return new LiveSqlObjects($this->db())->all();
    }

    private function db(): Connection
    {
        return DB::connection('pgsql');
    }
}
