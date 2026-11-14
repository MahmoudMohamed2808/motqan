<?php

namespace Database\Seeders;

use App\Enums\BudgetAlertType;
use App\Models\Team;
use Database\Seeders\Concerns\BulkSeeding;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/*
| Step 10/10 – Finalize budgets: add legacy order sums (mirroring
| BudgetService::processOrderSpending: order total hits the user's active
| budget and the merchant's category), recompute remaining and emit
| warning/exceeded/info alerts.
*/
class ArvilFinalizeSeeder extends Seeder
{
    use BulkSeeding;

    protected function seedOffset(): int
    {
        return 101;
    }

    public function run(): void
    {
        $this->initBulk();

        foreach (Team::all() as $team) {
            DB::transaction(function () use ($team) {
                $this->finalizeTeam($team);
            });
            $this->command->info("finalize: {$team->slug} OK");
        }
    }

    protected function finalizeTeam(Team $team): void
    {
        $tid = $team->id;

        $budgets = DB::table('budgets')->where('team_id', $tid)->get()->map(fn ($r) => (array) $r)->all();
        $categories = DB::table('budget_categories')->where('team_id', $tid)->get()->map(fn ($r) => (array) $r)->all();
        $catsByBudget = [];
        foreach ($categories as $c) {
            if ($c['budget_id']) {
                $catsByBudget[$c['budget_id']][] = $c;
            }
        }

        // Order sums per user within each budget period.
        $orderSums = DB::table('user_merchant_orders')
            ->where('team_id', $tid)
            ->selectRaw('user_id, DATE(created_at) as d, SUM(total_price) as s')
            ->groupBy('user_id', 'd')
            ->get();

        $alerts = [];
        $budgetUpdates = [];
        foreach ($budgets as $b) {
            $sum = 0.0;
            foreach ($orderSums as $os) {
                if ((int) $os->user_id === (int) $b['user_id'] && $os->d >= $b['start_date'] && $os->d <= $b['end_date']) {
                    $sum += (float) $os->s;
                }
            }
            $spent = round($b['spent_amount'] + $sum, 2);
            $budgetUpdates[$b['id']] = [
                'spent_amount' => $spent,
                'remaining_amount' => round($b['total_limit'] - $spent, 2),
            ];

            $pct = $b['total_limit'] > 0 ? round($spent / $b['total_limit'] * 100, 2) : 0;
            if ($spent > $b['total_limit']) {
                $alerts[] = $this->alert($tid, $b['user_id'], $b['id'], null, BudgetAlertType::EXCEEDED->value,
                    '🚨 تجاوزت ميزانيتك!',
                    "صرفت {$spent} جنيه من ميزانية {$b['total_limit']} جنيه. تجاوزت الحد بـ ".round($spent - $b['total_limit'], 2).' جنيه!',
                    $pct, $spent, false);
            } elseif ($pct >= $b['alert_percentage']) {
                $alerts[] = $this->alert($tid, $b['user_id'], $b['id'], null, BudgetAlertType::WARNING->value,
                    'تنبيه: وصلت لنسبة التنبيه في الميزانية',
                    "صرفت {$spent} جنيه من أصل {$b['total_limit']} جنيه ({$pct}٪) في ميزانية «{$b['name']}».",
                    $pct, $spent, $this->chance(40));
            }
            if ($b['auto_renew']) {
                $alerts[] = $this->alert($tid, $b['user_id'], $b['id'], null, BudgetAlertType::INFO->value,
                    'الميزانية بتتجدد تلقائياً',
                    "ميزانية «{$b['name']}» مفعّل لها التجديد التلقائي كل فترة.",
                    $pct, $spent, true);
            }
        }
        $this->bulkUpdateMany('budgets', $budgetUpdates);

        // Category spending from linked merchants' orders.
        $catSums = DB::table('user_merchant_orders as o')
            ->join('user_merchants as m', 'm.id', '=', 'o.user_merchant_id')
            ->where('o.team_id', $tid)
            ->whereNotNull('m.budget_category_id')
            ->selectRaw('m.budget_category_id as cid, SUM(o.total_price) as s')
            ->groupBy('cid')
            ->pluck('s', 'cid')
            ->all();

        $catUpdates = [];
        foreach ($categories as $c) {
            $spent = round($c['spent_amount'] + (float) ($catSums[$c['id']] ?? 0), 2);
            $catUpdates[$c['id']] = ['spent_amount' => $spent];
            $pct = $c['budget_limit'] > 0 ? round($spent / $c['budget_limit'] * 100, 2) : 0;
            if ($spent > $c['budget_limit']) {
                $alerts[] = $this->alert($tid, $c['user_id'], $c['budget_id'], $c['id'], BudgetAlertType::EXCEEDED->value,
                    'تجاوزت بند «'.$c['name'].'»!',
                    "صرفت {$spent} جنيه من أصل {$c['budget_limit']} جنيه في بند «{$c['name']}».",
                    $pct, $spent, false);
            } elseif ($pct >= 80) {
                $alerts[] = $this->alert($tid, $c['user_id'], $c['budget_id'], $c['id'], BudgetAlertType::DANGER->value,
                    'خطر: بند «'.$c['name'].'» قرب النفاد',
                    "وصل الصرف في بند «{$c['name']}» إلى {$pct}٪.",
                    $pct, $spent, $this->chance(50));
            }
        }
        $this->bulkUpdateMany('budget_categories', $catUpdates);
        $this->chunkInsert('budget_alerts', $alerts);
    }

    protected function alert(int $tid, int $uid, ?int $bid, ?int $cid, string $type, string $title, string $msg, float $pct, float $amount, bool $read): array
    {
        return [
            'team_id' => $tid, 'user_id' => $uid,
            'budget_id' => $bid, 'budget_category_id' => $cid,
            'type' => $type, 'title' => $title, 'message' => $msg,
            // decimal(5,2) column: cap at 999.99.
            'trigger_percentage' => min(999.99, round($pct, 2)), 'current_amount' => $amount,
            'is_read' => $read, 'read_at' => $read ? now()->subDays(mt_rand(0, 10)) : null,
            'created_at' => now(), 'updated_at' => now(),
        ];
    }
}

