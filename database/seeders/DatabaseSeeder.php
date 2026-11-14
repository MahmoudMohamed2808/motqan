<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/*
| Arvil production seeding chain (dependency order: parents → children).
| Run: php artisan migrate:fresh --seed   (SEED_SCALE=small|medium|large)
|
| Legacy seeders (MerchantSystemSeeder, EgyptianBusinessSeeder,
| MerchantDataSeeder, ChartOfAccountsSeeder) are superseded by the Arvil*
| chain below and kept only for reference — do not call them together
| with Arvil* on the same database (duplicate emails/teams).
*/
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        DB::disableQueryLog();

        $this->call([
            ArvilUsersSeeder::class,       // 1. users + teams + memberships
            ArvilChartSeeder::class,       // 2. base chart of accounts
            ArvilMasterSeeder::class,      // 3. payment accounts, suppliers, distributors, products + openings
            ArvilCustomerSeeder::class,    // 4. customers + sub-ledgers + portal links
            ArvilTradeSeeder::class,       // 5. purchases, sales, payments, returns (+journals/stock)
            ArvilInventorySeeder::class,   // 6. counts + fiscal closings
            ArvilBudgetSeeder::class,      // 7. budget + category shells
            ArvilLegacySeeder::class,      // 8. user-merchant domain (orders move balances)
            ArvilEngagementSeeder::class,  // 9. shares, transfers, feedback, notifications
            ArvilFinalizeSeeder::class,    // 10. budget spent/remaining + alerts
        ]);
    }
}
