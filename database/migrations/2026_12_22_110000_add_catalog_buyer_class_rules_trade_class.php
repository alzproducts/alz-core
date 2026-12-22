<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    private const string TRADE_CLASS = 'trade';

    // intentional: after staff (10) and the named care groups (50); before freemail (60) and domains containing "care" (70).
    private const int TRADE_PRIORITY = 55;

    private const string TRADE_MATCH_TYPE = 'exact';

    private const string TRADE_DOMAINS_CONFIG = 'catalog.buyer_class.trade_domains';

    private const array EXISTING_CLASSES = ['nhs', 'government', 'school', 'care_home', 'business', 'personal', 'staff'];

    public function up(): void
    {
        $domains = $this->tradeDomains();

        $this->allowClasses([...self::EXISTING_CLASSES, self::TRADE_CLASS]);

        // intentional: a domain that already has an exact rule keeps it, so a staff domain stays staff.
        DB::table('catalog.buyer_class_rules')->insertOrIgnore(array_map(static fn(string $domain): array => [
            'pattern' => $domain,
            'match_type' => self::TRADE_MATCH_TYPE,
            'buyer_class' => self::TRADE_CLASS,
            'priority' => self::TRADE_PRIORITY,
        ], $domains));
    }

    public function down(): void
    {
        DB::table('catalog.buyer_class_rules')->where('buyer_class', self::TRADE_CLASS)->delete();

        $this->allowClasses(self::EXISTING_CLASSES);
    }

    /** @param list<string> $classes */
    private function allowClasses(array $classes): void
    {
        $list = "'" . implode("', '", $classes) . "'";

        DB::statement(<<<SQL
            ALTER TABLE catalog.buyer_class_rules
                DROP CONSTRAINT buyer_class_rules_buyer_class_check,
                ADD CONSTRAINT buyer_class_rules_buyer_class_check CHECK (buyer_class IN ({$list}))
            SQL);
    }

    /** @return list<string> */
    private function tradeDomains(): array
    {
        $value = config(self::TRADE_DOMAINS_CONFIG);
        $domains = array_values(array_unique(array_filter(
            array_map(static fn(string $domain): string => mb_strtolower(mb_trim($domain)), explode(',', is_string($value) ? $value : '')),
            static fn(string $domain): bool => $domain !== '',
        )));

        if ($domains === [] && app()->isProduction()) {
            throw new LogicException('Set BUYER_CLASS_TRADE_DOMAINS before migrating production');
        }

        return $domains;
    }
};
