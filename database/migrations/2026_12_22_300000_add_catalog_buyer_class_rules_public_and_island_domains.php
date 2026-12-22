<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    /** Priority => [class, match type, domains]; the priorities are those the existing rules of each class use. */
    private const array RULES = [
        10 => ['staff', 'exact', ['alzpoducts.co.uk']],
        30 => ['government', 'exact', ['gov.gg', 'gov.im']],
        31 => ['government', 'subdomain', ['gov.gg', 'gov.im']],
        60 => ['personal', 'exact', [
            'virgin.net', 'onetel.com', 'freeuk.com', 'madasafish.com', 'manx.net', 'phonecoop.coop', 'clara.co.uk',
            'tinyworld.co.uk', 'doctors.org.uk', 'xtra.co.nz', 'bigpond.com', 'email.com',
        ]],
    ];

    public function up(): void
    {
        // intentional: upsert, since a domain may already have a rule seeded from the environment's private lists.
        DB::table('catalog.buyer_class_rules')->upsert($this->rows(), ['pattern', 'match_type'], ['buyer_class', 'priority']);
    }

    public function down(): void
    {
        foreach ($this->rows() as $row) {
            DB::table('catalog.buyer_class_rules')->where($row)->delete();
        }
    }

    /** @return list<array{pattern: string, match_type: string, buyer_class: string, priority: int}> */
    private function rows(): array
    {
        $rows = [];
        foreach (self::RULES as $priority => [$class, $matchType, $domains]) {
            foreach ($domains as $domain) {
                $rows[] = ['pattern' => $domain, 'match_type' => $matchType, 'buyer_class' => $class, 'priority' => $priority];
            }
        }

        return $rows;
    }
};
