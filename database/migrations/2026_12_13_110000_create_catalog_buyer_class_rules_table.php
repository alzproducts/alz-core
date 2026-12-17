<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Domain rules that map an email to a buyer class, and the one function that applies them. A new or changed rule is a
 * row insert or update here; the views that expose buyer_class call the function and never change for a rule.
 */
return new class extends Migration {
    private const string FUNCTION = 'catalog.buyer_class_for_email(text)';

    /** The class of an email with no usable domain. */
    private const string UNKNOWN_CLASS = 'unknown';

    /** The class of a domain no rule matches. */
    private const string DEFAULT_CLASS = 'business';

    /** Every class a rule may assign. */
    private const array RULE_CLASSES = ['nhs', 'government', 'school', 'care_home', 'business', 'personal', 'staff'];

    /** Captures the domain of a lower-cased, trimmed email; an email it does not match has no usable domain. */
    private const string EMAIL_DOMAIN_PATTERN = '^[^@[:space:]]+@([a-z0-9-]+(?:\\.[a-z0-9-]+)+)$';

    /**
     * Exact-domain rules whose domains are kept out of this public repo: priority => [class, catalog config key]. Each
     * config value is a comma-separated domain list from the environment (config/catalog.php buyer_class).
     */
    private const array PRIVATE_RULES = [
        10 => ['staff', 'catalog.buyer_class.staff_domains'],
        50 => ['care_home', 'catalog.buyer_class.care_home_group_domains'],
    ];

    /** Lowest priority wins across RULES and PRIVATE_RULES; a domain no rule matches is DEFAULT_CLASS. */
    private const array RULES = [
        20 => ['nhs', 'exact', ['nhs.net', 'nhs.uk', 'nhs.scot', 'hscni.net']],
        21 => ['nhs', 'subdomain', ['nhs.uk', 'nhs.scot', 'hscni.net']],
        30 => ['government', 'exact', ['gov.uk', 'gov.scot', 'gov.wales', 'llyw.cymru', 'police.uk', 'mod.uk']],
        31 => ['government', 'subdomain', ['gov.uk', 'gov.scot', 'gov.wales', 'llyw.cymru', 'police.uk', 'mod.uk']],
        40 => ['school', 'subdomain', ['sch.uk', 'ac.uk']],
        60 => ['personal', 'exact', [
            'gmail.com', 'googlemail.com', 'outlook.com', 'ymail.com', 'rocketmail.com', 'icloud.com', 'me.com',
            'mac.com', 'btinternet.com', 'btopenworld.com', 'btconnect.com', 'sky.com', 'talktalk.net', 'tiscali.co.uk',
            'virginmedia.com', 'blueyonder.co.uk', 'ntlworld.com', 'msn.com', 'proton.me', 'protonmail.com',
            'zen.co.uk', 'lineone.net', 'talk21.com', 'fastmail.com', 'duck.com', 'uwclub.net', 'compuserve.com',
            'comcast.net', 'mail.com',
        ]],
        61 => ['personal', 'prefix', ['hotmail', 'live', 'yahoo', 'aol', 'gmx']],
        70 => ['care_home', 'contains', ['care', 'nursing', 'dementia']],
    ];

    public function up(): void
    {
        // intentional: 'carehome' and 'healthcare' from the rule list are covered by the 'care' contains rule.
        DB::statement($this->withValues(<<<'SQL'
            CREATE TABLE catalog.buyer_class_rules (
                id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                pattern text NOT NULL CHECK (pattern = lower(pattern) AND pattern <> ''),
                match_type text NOT NULL CHECK (match_type IN ('exact', 'subdomain', 'prefix', 'contains')),
                buyer_class text NOT NULL CHECK (buyer_class IN ({RULE_CLASSES})),
                priority integer NOT NULL,
                UNIQUE (pattern, match_type)
            )
            SQL));

        // intentional: the catalog default privileges grant authenticated write access; the rules change only by migration.
        DB::statement('REVOKE ALL ON catalog.buyer_class_rules FROM authenticated, anon');

        DB::statement(<<<'SQL'
            COMMENT ON TABLE catalog.buyer_class_rules IS
            'Email domain rules for catalog.buyer_class_for_email. match_type: exact (domain equals pattern), subdomain '
            '(domain ends in ''.'' || pattern), prefix (domain starts with pattern || ''.''), contains (pattern anywhere '
            'in the domain). The matching rule with the lowest priority wins; no match is business.'
            SQL);

        $rules = self::RULES;
        foreach (self::PRIVATE_RULES as $priority => [$class, $configKey]) {
            $rules[$priority] = [$class, 'exact', $this->privateDomains($configKey)];
        }

        $rows = [];
        foreach ($rules as $priority => [$class, $matchType, $patterns]) {
            foreach ($patterns as $pattern) {
                $rows[] = ['pattern' => $pattern, 'match_type' => $matchType, 'buyer_class' => $class, 'priority' => $priority];
            }
        }
        DB::table('catalog.buyer_class_rules')->insert($rows);

        // intentional: SECURITY DEFINER so a view reader needs EXECUTE only, not SELECT on the rules table. PARALLEL SAFE
        // because the default (UNSAFE) would stop every query over catalog.orders_view from planning parallel workers.
        DB::statement($this->withValues(<<<'SQL'
            CREATE FUNCTION catalog.buyer_class_for_email(email text)
            RETURNS text
            LANGUAGE sql
            STABLE
            PARALLEL SAFE
            SECURITY DEFINER
            SET search_path = ''
            AS $fn$
            SELECT CASE
                WHEN d.domain IS NULL THEN {UNKNOWN_CLASS}
                ELSE coalesce((
                    SELECT r.buyer_class
                    FROM catalog.buyer_class_rules r
                    WHERE CASE r.match_type
                        WHEN 'exact' THEN d.domain = r.pattern
                        WHEN 'subdomain' THEN right(d.domain, length(r.pattern) + 1) = '.' || r.pattern
                        WHEN 'prefix' THEN left(d.domain, length(r.pattern) + 1) = r.pattern || '.'
                        WHEN 'contains' THEN strpos(d.domain, r.pattern) > 0
                    END
                    ORDER BY r.priority, r.id
                    LIMIT 1
                ), {DEFAULT_CLASS})
            END
            FROM (
                SELECT substring(lower(btrim(email)) FROM {EMAIL_DOMAIN_PATTERN}) AS domain
            ) d
            $fn$
            SQL));

        DB::statement('REVOKE ALL ON FUNCTION ' . self::FUNCTION . ' FROM PUBLIC, anon');
        DB::statement('GRANT EXECUTE ON FUNCTION ' . self::FUNCTION . ' TO authenticated, service_role');
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS ' . self::FUNCTION);
        DB::statement('DROP TABLE IF EXISTS catalog.buyer_class_rules');
    }

    /**
     * The lower-cased domains a private rule's config value lists. Production refuses an empty list, since its orders
     * would silently fall through to another class.
     *
     * @return list<string>
     */
    private function privateDomains(string $configKey): array
    {
        $value = config($configKey);
        $domains = array_values(array_unique(array_filter(
            array_map(static fn(string $domain): string => mb_strtolower(mb_trim($domain)), explode(',', is_string($value) ? $value : '')),
            static fn(string $domain): bool => $domain !== '',
        )));

        if ($domains === [] && app()->isProduction()) {
            throw new LogicException("Set the environment list behind {$configKey} before migrating production");
        }

        return $domains;
    }

    /** The SQL with each {NAME} replaced by the quoted value (or comma-separated quoted list) of the constant above. */
    private function withValues(string $sql): string
    {
        $values = [
            'UNKNOWN_CLASS' => [self::UNKNOWN_CLASS],
            'DEFAULT_CLASS' => [self::DEFAULT_CLASS],
            'RULE_CLASSES' => self::RULE_CLASSES,
            'EMAIL_DOMAIN_PATTERN' => [self::EMAIL_DOMAIN_PATTERN],
        ];
        $replacements = [];
        foreach ($values as $name => $list) {
            $quoted = array_map(static fn(string $value): string => "'" . str_replace("'", "''", $value) . "'", $list);
            $replacements['{' . $name . '}'] = implode(', ', $quoted);
        }

        $sql = strtr($sql, $replacements);

        if (preg_match('/\{[A-Z_]+\}/', $sql, $unknown) === 1) {
            throw new LogicException("Unknown business value {$unknown[0]} in the buyer_class_rules SQL");
        }

        return $sql;
    }
};
