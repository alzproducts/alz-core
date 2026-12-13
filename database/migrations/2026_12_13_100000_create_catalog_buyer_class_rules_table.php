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

    /** Lowest priority wins; a domain no rule matches is business. */
    private const array RULES = [
        10 => ['staff', 'exact', ['alzproducts.co.uk', 'alzstoreuk.com']],
        20 => ['nhs', 'exact', ['nhs.net', 'nhs.uk', 'nhs.scot', 'hscni.net']],
        21 => ['nhs', 'subdomain', ['nhs.uk', 'nhs.scot', 'hscni.net']],
        30 => ['government', 'exact', ['gov.uk', 'gov.scot', 'gov.wales', 'llyw.cymru', 'police.uk', 'mod.uk']],
        31 => ['government', 'subdomain', ['gov.uk', 'gov.scot', 'gov.wales', 'llyw.cymru', 'police.uk', 'mod.uk']],
        40 => ['school', 'subdomain', ['sch.uk', 'ac.uk']],
        50 => ['care_home', 'exact', [
            'mmcg.co.uk', 'mha.org.uk', 'osjct.co.uk', 'njch.co.uk', 'starandgarter.org', 'sanctuary.co.uk',
            'milestonestrust.org.uk', 'priorygroup.com', 'porthaven.co.uk', 'certitude.org.uk', 'achievetogether.co.uk',
            'carongroup.wales', 'bthgroup.org', 'cornerstonehc.co.uk', 'curocaregroup.co.uk', 'bramleyhealth.co.uk',
            'electushc.com', 'exemplarhc.com',
        ]],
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
        DB::statement(<<<'SQL'
            CREATE TABLE catalog.buyer_class_rules (
                id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                pattern text NOT NULL CHECK (pattern = lower(pattern) AND pattern <> ''),
                match_type text NOT NULL CHECK (match_type IN ('exact', 'subdomain', 'prefix', 'contains')),
                buyer_class text NOT NULL CHECK (
                    buyer_class IN ('nhs', 'government', 'school', 'care_home', 'business', 'personal', 'staff')
                ),
                priority integer NOT NULL,
                UNIQUE (pattern, match_type)
            )
            SQL);

        DB::statement(<<<'SQL'
            COMMENT ON TABLE catalog.buyer_class_rules IS
            'Email domain rules for catalog.buyer_class_for_email. match_type: exact (domain equals pattern), subdomain '
            '(domain ends in ''.'' || pattern), prefix (domain starts with pattern || ''.''), contains (pattern anywhere '
            'in the domain). The matching rule with the lowest priority wins; no match is business.'
            SQL);

        $rows = [];
        foreach (self::RULES as $priority => [$class, $matchType, $patterns]) {
            foreach ($patterns as $pattern) {
                $rows[] = ['pattern' => $pattern, 'match_type' => $matchType, 'buyer_class' => $class, 'priority' => $priority];
            }
        }
        DB::table('catalog.buyer_class_rules')->insert($rows);

        // intentional: SECURITY DEFINER so a view reader needs EXECUTE only, not SELECT on the rules table.
        DB::statement(<<<'SQL'
            CREATE FUNCTION catalog.buyer_class_for_email(email text)
            RETURNS text
            LANGUAGE sql
            STABLE
            SECURITY DEFINER
            SET search_path = ''
            AS $fn$
            SELECT CASE
                WHEN d.domain IS NULL THEN 'unknown'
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
                ), 'business')
            END
            FROM (
                SELECT substring(lower(btrim(email)) FROM '^[^@[:space:]]+@([a-z0-9-]+(?:\.[a-z0-9-]+)+)$') AS domain
            ) d
            $fn$
            SQL);

        DB::statement('REVOKE ALL ON FUNCTION ' . self::FUNCTION . ' FROM PUBLIC, anon');
        DB::statement('GRANT EXECUTE ON FUNCTION ' . self::FUNCTION . ' TO authenticated, service_role');
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS ' . self::FUNCTION);
        DB::statement('DROP TABLE IF EXISTS catalog.buyer_class_rules');
    }
};
