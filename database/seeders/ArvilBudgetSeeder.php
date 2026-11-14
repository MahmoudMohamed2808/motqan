<?php

namespace Database\Seeders;

use App\Enums\BudgetPeriod;
use App\Models\Team;
use Database\Seeders\Concerns\BulkSeeding;
use Database\Seeders\Data\EgyptianCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/*
| Step 7/10 – Budget shells: merchant categories per team, budgets with
| base spending for users, categories with base spending. Final spent /
| remaining / alerts are computed in ArvilFinalizeSeeder after the
| legacy orders exist (mirrors BudgetService::processOrderSpending).
*/
class ArvilBudgetSeeder extends Seeder
{
    use BulkSeeding;

    protected function seedOffset(): int
    {
        return 77;
    }

    public const MERCHANT_CATEGORIES = [
        ['بقالة', '🛒', '#16a34a'],
        ['ألبان وأجبان', '🧀', '#f59e0b'],
        ['منظفات', '🧴', '#2563eb'],
        ['عطارة وبهارات', '🌿', '#65a30d'],
        ['مشروبات', '🥤', '#0891b2'],
        ['مجمدات', '❄️', '#0ea5e9'],
        ['عناية شخصية', '💄', '#db2777'],
        ['حلويات وسناكس', '🍬', '#f97316'],
    ];

    public function run(): void
    {
        $this->initBulk();
        $vol = config('seeding.volumes');

        foreach (Team::all() as $team) {
            DB::transaction(function () use ($team, $vol) {
                $this->seedTeam($team, $vol['budgets']);
            });
            $this->command->info("budgets: {$team->slug} OK");
        }
    }

    protected function seedTeam(Team $team, int $totalBudgets): void
    {
        $tid = $team->id;

        // Merchant categories (fixed list per team).
        $mcats = [];
        foreach (self::MERCHANT_CATEGORIES as [$name, $icon, $color]) {
            $mcats[] = [
                'team_id' => $tid, 'name' => $name, 'icon' => $icon, 'color' => $color,
                'created_at' => now(), 'updated_at' => now(),
            ];
        }
        $mcatIds = $this->chunkInsertIds('merchant_categories', $mcats);

        // Candidate budget owners: team members (users + merchants).
        $members = DB::table('team_user')->where('team_id', $tid)->pluck('user_id')->all();
        if ($members === []) {
            return;
        }
        shuffle($members);

        $perTeam = max(1, (int) round($totalBudgets / max(1, Team::count())));
        $budgetRows = [];
        $chosen = [];
        for ($i = 0; $i < $perTeam; $i++) {
            $uid = $members[$i % count($members)];
            $period = $this->wpick([['monthly', 60], ['yearly', 15], ['weekly', 10], ['daily', 5], ['custom', 10]]);
            $start = match ($period) {
                'monthly' => now($this->tz)->startOfMonth(),
                'yearly' => now($this->tz)->startOfYear(),
                'weekly' => now($this->tz)->startOfWeek(),
                'daily' => now($this->tz)->startOfDay(),
                default => now($this->tz)->subDays(mt_rand(10, 90)),
            };
            $end = match ($period) {
                'monthly' => now($this->tz)->endOfMonth(),
                'yearly' => now($this->tz)->endOfYear(),
                'weekly' => now($this->tz)->endOfWeek(),
                'daily' => now($this->tz)->endOfDay(),
                default => now($this->tz)->addDays(mt_rand(20, 120)),
            };
            $limit = $period === 'yearly' ? mt_rand(200000, 1200000) : ($period === 'monthly' ? mt_rand(15000, 150000) : mt_rand(3000, 40000));
            $base = round($limit * (mt_rand(30, 95) / 100), 2);

            $budgetRows[] = [
                'team_id' => $tid, 'user_id' => $uid,
                'name' => $this->pick(['ميزانية المحل الشهرية', 'ميزانية البيت', 'ميزانية التشغيل', 'ميزانية المصروفات']),
                'description' => 'متابعة المصروفات أول بأول',
                'period' => $period,
                'total_limit' => $limit,
                'spent_amount' => $base, // base; legacy order sums added in Finalize
                'remaining_amount' => round($limit - $base, 2),
                'start_date' => $start->format('Y-m-d'), 'end_date' => $end->format('Y-m-d'),
                'alert_percentage' => 80,
                'is_active' => $this->chance(90),
                'auto_renew' => $this->chance(35),
                'created_at' => $this->fmt($start), 'updated_at' => $this->fmt($start),
            ];
            $chosen[] = $uid;
        }
        $budgetIds = $this->chunkInsertIds('budgets', $budgetRows);

        // Categories per budget (4-7 of the fixed list, unique names).
        $catRows = [];
        foreach ($budgetRows as $b => $bRow) {
            $pool = EgyptianCatalog::BUDGET_CATEGORIES;
            shuffle($pool);
            $take = array_slice($pool, 0, mt_rand(4, 7));
            foreach ($take as $j => [$name, $desc, $icon, $color]) {
                $limit = round($bRow['total_limit'] * (mt_rand(8, 35) / 100), 2);
                $base = round($limit * (mt_rand(20, 100) / 100), 2);
                $catRows[] = [
                    'team_id' => $tid, 'user_id' => $bRow['user_id'], 'budget_id' => $budgetIds[$b],
                    'name' => $name, 'description' => $desc,
                    'budget_limit' => $limit, 'spent_amount' => $base,
                    'icon' => $icon, 'color' => $color,
                    'is_active' => true, 'sort_order' => $j,
                    'created_at' => $bRow['created_at'], 'updated_at' => $bRow['updated_at'],
                ];
            }
        }
        $this->chunkInsert('budget_categories', $catRows);
    }
}

