<?php

declare(strict_types=1);

namespace Fixtures\LongSqlHeredocRule\App\Database;

final class Queries
{
    public const string LONG_LABELLED = <<<'SQL'
            UPDATE t SET a = 1
            , c0
            , c1
            , c2
            , c3
            , c4
            , c5
            , c6
            , c7
            , c8
            , c9
            , c10
            , c11
            , c12
            , c13
            , c14
            , c15
            , c16
            , c17
            , c18
            , c19
            , c20
            , c21
            , c22
            , c23
            , c24
            , c25
            , c26
            , c27
            , c28
            , c29
            SQL;

    public const string AT_LIMIT = <<<'SQL'
            SELECT a
            , c0
            , c1
            , c2
            , c3
            , c4
            , c5
            , c6
            , c7
            , c8
            , c9
            , c10
            , c11
            , c12
            , c13
            , c14
            , c15
            , c16
            , c17
            , c18
            , c19
            , c20
            , c21
            , c22
            , c23
            , c24
            , c25
            , c26
            , c27
            , c28
            SQL;

    public const string LONG_SELECT = <<<'TEXT'
            select a
            , c0
            , c1
            , c2
            , c3
            , c4
            , c5
            , c6
            , c7
            , c8
            , c9
            , c10
            , c11
            , c12
            , c13
            , c14
            , c15
            , c16
            , c17
            , c18
            , c19
            , c20
            , c21
            , c22
            , c23
            , c24
            , c25
            , c26
            , c27
            , c28
            , c29
            TEXT;

    public const string LONG_GAQL = <<<'GAQL'
            SELECT campaign.id
            , c0
            , c1
            , c2
            , c3
            , c4
            , c5
            , c6
            , c7
            , c8
            , c9
            , c10
            , c11
            , c12
            , c13
            , c14
            , c15
            , c16
            , c17
            , c18
            , c19
            , c20
            , c21
            , c22
            , c23
            , c24
            , c25
            , c26
            , c27
            , c28
            , c29
            GAQL;

    public const string LONG_PROSE = <<<'TEXT'
            Dear customer
            , c0
            , c1
            , c2
            , c3
            , c4
            , c5
            , c6
            , c7
            , c8
            , c9
            , c10
            , c11
            , c12
            , c13
            , c14
            , c15
            , c16
            , c17
            , c18
            , c19
            , c20
            , c21
            , c22
            , c23
            , c24
            , c25
            , c26
            , c27
            , c28
            , c29
            TEXT;

    public function interpolated(string $table): string
    {
        return <<<SQL
            WITH x AS (SELECT 1) SELECT * FROM {$table}
            , c0
            , c1
            , c2
            , c3
            , c4
            , c5
            , c6
            , c7
            , c8
            , c9
            , c10
            , c11
            , c12
            , c13
            , c14
            , c15
            , c16
            , c17
            , c18
            , c19
            , c20
            , c21
            , c22
            , c23
            , c24
            , c25
            , c26
            , c27
            , c28
            , c29
            SQL;
    }
}
