<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Database;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use LogicException;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
final class BuyerClassTradeMigrationTest extends TestCase
{
    use DatabaseTransactions;

    private const string MIGRATION = 'migrations/2026_12_22_110000_add_catalog_buyer_class_rules_trade_class.php';

    protected function setUp(): void
    {
        parent::setUp();

        $this->migration()->down();
    }

    #[Test]
    public function the_trade_migration_refuses_production_without_trade_domains(): void
    {
        $before = $this->rulesAndClassCheck();
        \config(['catalog.buyer_class.trade_domains' => ' , ']);
        $this->app['env'] = 'production';

        try {
            $this->migration()->up();
            self::fail('The migration ran in production with no trade domains');
        } catch (LogicException) {
            $this->assertSame($before, $this->rulesAndClassCheck());
        } finally {
            $this->app['env'] = 'testing';
        }
    }

    #[Test]
    public function the_listed_domains_class_as_trade_except_one_already_listed_as_staff(): void
    {
        DB::table('catalog.buyer_class_rules')->insert([
            'pattern' => 'ourstaff.example',
            'match_type' => 'exact',
            'buyer_class' => 'staff',
            'priority' => 10,
        ]);
        \config(['catalog.buyer_class.trade_domains' => 'ResellerCo.example, careresellers.example,ourstaff.example']);

        $this->migration()->up();

        $this->assertSame(['trade', 'trade', 'staff', 'care_home'], [
            $this->classOf('buying@resellerco.example'),
            $this->classOf('buying@careresellers.example'),
            $this->classOf('sales@ourstaff.example'),
            $this->classOf('manager@sunnysidecare.example'),
        ]);
    }

    private function classOf(string $email): mixed
    {
        return DB::scalar('SELECT catalog.buyer_class_for_email(?)', [$email]);
    }

    /** @return array{string, string} */
    private function rulesAndClassCheck(): array
    {
        return [
            DB::table('catalog.buyer_class_rules')->orderBy('id')->get()->toJson(),
            (string) DB::scalar(
                "SELECT pg_get_constraintdef(oid) FROM pg_constraint WHERE conname = 'buyer_class_rules_buyer_class_check'",
            ),
        ];
    }

    private function migration(): Migration
    {
        return require \database_path(self::MIGRATION);
    }
}
