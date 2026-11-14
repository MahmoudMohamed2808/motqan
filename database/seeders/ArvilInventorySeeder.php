<?php

namespace Database\Seeders;

use App\Enums\InventoryCountStatus;
use App\Enums\StockMovementType;
use App\Models\Account;
use App\Models\Team;
use App\Support\ChartAccountCodes;
use Database\Seeders\Concerns\BulkSeeding;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/*
| Step 6/10 – Inventory counts (draft/in_progress/completed + approved with
| real gain/loss journals and stock movements, replicating
| InventoryCountService::approveAndPost) and draft fiscal-year closings
| with revenue/expense computed from posted journals.
*/
class ArvilInventorySeeder extends Seeder
{
    use BulkSeeding;

    protected function seedOffset(): int
    {
        return 66;
    }

    public function run(): void
    {
        $this->initBulk();
        $vol = config('seeding.volumes');

        foreach (Team::all() as $team) {
            DB::transaction(function () use ($team, $vol) {
                $this->seedTeam($team, $vol['counts_per_team']);
            });
            $this->command->info("inventory: {$team->slug} OK");
        }
    }

    protected function seedTeam(Team $team, int $count): void
    {
        $tid = $team->id;
        $codeMap = Account::where('team_id', $tid)->pluck('id', 'code')->all();
        $ownerId = (int) DB::table('team_user')->where('team_id', $tid)->where('role', 'owner')->value('user_id');

        $products = DB::table('merchant_products')->where('team_id', $tid)->get()->map(fn ($p) => (array) $p)->all();
        $stock = [];
        foreach ($products as $p) {
            $stock[$p['id']] = ['qty' => (float) $p['stock_quantity'], 'cost' => (float) $p['cost'], 'name' => $p['name'], 'unit' => $p['unit']];
        }
        $pids = array_keys($stock);

        $countNo = (int) DB::table('inventory_counts')->where('team_id', $tid)->max(DB::raw('CAST(SUBSTRING(count_number, 5) AS UNSIGNED)'));
        $countRows = [];
        for ($i = 0; $i < $count; $i++) {
            $countNo++;
            $date = $this->dayAgo(mt_rand(0, 60), 10, 20);
            $roll = mt_rand(1, 100);
            $status = $roll <= 25 ? InventoryCountStatus::DRAFT->value : ($roll <= 50 ? InventoryCountStatus::IN_PROGRESS->value : ($roll <= 80 ? InventoryCountStatus::COMPLETED->value : InventoryCountStatus::APPROVED->value));
            $countRows[] = [
                'team_id' => $tid,
                'count_number' => 'INV-'.str_pad((string) $countNo, 5, '0', STR_PAD_LEFT),
                'count_date' => $date->format('Y-m-d'),
                'fiscal_year' => (int) $date->format('Y'),
                'status' => $status,
                'notes' => $this->pick(['الجرد الشهري الدوري', 'جرد مفاجئ على الأصناف سريعة الحركة', 'جرد ربع سنوي شامل', 'جرد المخزن الرئيسي']),
                'created_by' => $ownerId,
                'created_at' => $this->fmt($date), 'updated_at' => $this->fmt($date),
                '_date' => $date,
            ];
        }
        $clean = array_map(fn ($r) => array_diff_key($r, ['_date' => 1]), $countRows);
        $countIds = $this->chunkInsertIds('inventory_counts', $clean);

        $entryNo = $this->maxEntryNumber($tid);
        $entries = [];
        $lines = [];
        $movements = [];
        $itemRows = [];
        $countUpdates = [];

        foreach ($countRows as $n => $c) {
            $cid = $countIds[$n];
            $sample = $pids;
            shuffle($sample);
            $sample = array_slice($sample, 0, mt_rand(15, min(40, count($sample))));
            $bookTotal = 0.0;
            $countedTotal = 0.0;
            $gain = 0.0;
            $loss = 0.0;

            foreach ($sample as $pid) {
                $s = $stock[$pid];
                $bookQty = round($s['qty'], 2);
                $countedQty = null;
                if ($c['status'] === InventoryCountStatus::COMPLETED->value || $c['status'] === InventoryCountStatus::APPROVED->value || $this->chance(90)) {
                    $rate = $this->chance(25) ? 0 : mt_rand(-300, 200) / 10000;
                    $countedQty = max(0, round($bookQty * (1 + $rate), 2));
                }
                $variance = $countedQty === null ? 0 : round($countedQty - $bookQty, 2);
                $itemRows[] = [
                    'inventory_count_id' => $cid,
                    'merchant_product_id' => $pid,
                    'product_name' => $s['name'],
                    'unit' => $s['unit'],
                    'book_quantity' => $bookQty,
                    'counted_quantity' => $countedQty,
                    'variance_quantity' => $variance,
                    'unit_cost' => $s['cost'],
                    'book_value' => round($bookQty * $s['cost'], 2),
                    'counted_value' => $countedQty === null ? 0 : round($countedQty * $s['cost'], 2),
                    'variance_value' => round($variance * $s['cost'], 2),
                    'notes' => $variance != 0 ? 'فرق جرد – قيد المراجعة' : null,
                    'created_at' => $this->fmt($c['_date']), 'updated_at' => $this->fmt($c['_date']),
                ];
                $bookTotal += $bookQty * $s['cost'];
                if ($countedQty !== null) {
                    $countedTotal += $countedQty * $s['cost'];
                }

                if ($c['status'] === InventoryCountStatus::APPROVED->value && $variance != 0 && $countedQty !== null) {
                    if ($variance > 0) {
                        $before = $stock[$pid]['qty'];
                        $stock[$pid]['qty'] = round($before + $variance, 2);
                        $movements[] = $this->gainLossMovement($tid, $pid, StockMovementType::INVENTORY_GAIN, $variance, $s['cost'], $before, $stock[$pid]['qty'], $cid, $c['_date'], $ownerId);
                        $gain += $variance * $s['cost'];
                    } else {
                        $before = $stock[$pid]['qty'];
                        $stock[$pid]['qty'] = round(max(0, $before + $variance), 2);
                        $movements[] = $this->gainLossMovement($tid, $pid, StockMovementType::INVENTORY_LOSS, abs($variance), $s['cost'], $before, $stock[$pid]['qty'], $cid, $c['_date'], $ownerId);
                        $loss += abs($variance * $s['cost']);
                    }
                }
            }

            $upd = [
                'total_book_value' => round($bookTotal, 2),
                'total_counted_value' => round($countedTotal, 2),
                'variance_value' => round($countedTotal - $bookTotal, 2),
            ];

            if ($c['status'] === InventoryCountStatus::APPROVED->value && ($gain > 0 || $loss > 0)) {
                $entryNo++;
                $d = $this->fmt($c['_date']);
                $entries[] = [
                    'team_id' => $tid,
                    'entry_number' => str_pad((string) $entryNo, 7, '0', STR_PAD_LEFT),
                    'entry_date' => $c['_date']->format('Y-m-d'),
                    'description' => 'تسوية جرد سنوي — '.$c['count_number'],
                    'status' => 'posted',
                    'reference_type' => 'App\Models\InventoryCount',
                    'reference_id' => $cid,
                    'created_by' => $ownerId,
                    'posted_at' => $d, 'created_at' => $d, 'updated_at' => $d,
                    '_tkey' => count($entries),
                ];
                $tkey = count($entries) - 1;
                if ($gain > 0) {
                    $lines[] = ['tkey' => $tkey, 'account_id' => $codeMap[ChartAccountCodes::INVENTORY], 'debit_amount' => round($gain, 2), 'credit_amount' => 0, 'description' => 'فائض جرد', 'created_at' => $d, 'updated_at' => $d];
                    $lines[] = ['tkey' => $tkey, 'account_id' => $codeMap[ChartAccountCodes::MISCELLANEOUS_REVENUE], 'debit_amount' => 0, 'credit_amount' => round($gain, 2), 'description' => 'إيراد فائض جرد', 'created_at' => $d, 'updated_at' => $d];
                }
                if ($loss > 0) {
                    $lines[] = ['tkey' => $tkey, 'account_id' => $codeMap[ChartAccountCodes::COGS], 'debit_amount' => round($loss, 2), 'credit_amount' => 0, 'description' => 'عجز جرد', 'created_at' => $d, 'updated_at' => $d];
                    $lines[] = ['tkey' => $tkey, 'account_id' => $codeMap[ChartAccountCodes::INVENTORY], 'debit_amount' => 0, 'credit_amount' => round($loss, 2), 'description' => 'خصم مخزون جرد', 'created_at' => $d, 'updated_at' => $d];
                }
                $upd['approved_by'] = $ownerId;
                $upd['approved_at'] = $d;
                $upd['_entryTkey'] = $tkey;
            }
            $countUpdates[$cid] = $upd;
        }

        $this->chunkInsert('inventory_count_items', $itemRows);

        $entryMap = [];
        if ($entries !== []) {
            $eRows = array_map(fn ($e) => array_diff_key($e, ['_tkey' => 1]), $entries);
            $eIds = $this->chunkInsertIds('journal_entries', $eRows);
            foreach ($entries as $n => $e) {
                $entryMap[$e['_tkey']] = $eIds[$n];
            }
            foreach ($lines as &$l) {
                $l['journal_entry_id'] = $entryMap[$l['tkey']];
                unset($l['tkey']);
            }
            unset($l);
            $this->chunkInsert('journal_lines', $lines);
        }
        foreach ($countUpdates as $cid => $upd) {
            if (isset($upd['_entryTkey'])) {
                $upd['journal_entry_id'] = $entryMap[$upd['_entryTkey']];
                unset($upd['_entryTkey']);
            }
            DB::table('inventory_counts')->where('id', $cid)->update($upd);
        }
        $this->chunkInsert('stock_movements', $movements);

        $stockMap = [];
        foreach ($stock as $pid => $s) {
            $stockMap[$pid] = ['stock_quantity' => round($s['qty'], 2)];
        }
        $this->bulkUpdateMany('merchant_products', $stockMap);

        $this->seedFiscalDrafts($team, $ownerId);
    }

    protected function gainLossMovement(int $tid, int $pid, StockMovementType $type, float $qty, float $cost, float $before, float $after, int $countId, \Carbon\Carbon $date, int $ownerId): array
    {
        $d = $this->fmt($date);

        return [
            'team_id' => $tid, 'merchant_product_id' => $pid,
            'movement_type' => $type->value, 'direction' => $type->direction(),
            'quantity' => round($qty, 2), 'unit_cost' => round($cost, 2),
            'total_cost' => round($qty * $cost, 2),
            'quantity_before' => round($before, 2), 'quantity_after' => round($after, 2),
            'reference_type' => 'App\Models\InventoryCount', 'reference_id' => $countId,
            'notes' => $type === StockMovementType::INVENTORY_GAIN ? 'فائض جرد معتمد' : 'عجز جرد معتمد',
            'created_by' => $ownerId, 'created_at' => $d, 'updated_at' => $d,
        ];
    }

    protected function maxEntryNumber(int $tid): int
    {
        $max = DB::table('journal_entries')->where('team_id', $tid)->max('entry_number');

        return $max ? (int) $max : 0;
    }

    protected function seedFiscalDrafts(Team $team, int $ownerId): void
    {
        $tid = $team->id;
        $year = (int) now($this->tz)->format('Y');
        $prevAfter = 0.0;

        foreach ([$year - 2, $year - 1] as $fy) {
            if (DB::table('fiscal_year_closings')->where('team_id', $tid)->where('fiscal_year', $fy)->exists()) {
                continue;
            }
            $revenue = (float) DB::table('journal_lines as jl')
                ->join('journal_entries as je', 'je.id', '=', 'jl.journal_entry_id')
                ->join('accounts as a', 'a.id', '=', 'jl.account_id')
                ->where('je.team_id', $tid)->where('je.status', 'posted')
                ->whereYear('je.entry_date', $fy)->where('a.type', 'revenue')
                ->selectRaw('COALESCE(SUM(jl.credit_amount - jl.debit_amount), 0) as v')->value('v');
            $expense = (float) DB::table('journal_lines as jl')
                ->join('journal_entries as je', 'je.id', '=', 'jl.journal_entry_id')
                ->join('accounts as a', 'a.id', '=', 'jl.account_id')
                ->where('je.team_id', $tid)->where('je.status', 'posted')
                ->whereYear('je.entry_date', $fy)->where('a.type', 'expense')
                ->selectRaw('COALESCE(SUM(jl.debit_amount - jl.credit_amount), 0) as v')->value('v');
            $net = round($revenue - $expense, 2);

            DB::table('fiscal_year_closings')->insert([
                'team_id' => $tid, 'fiscal_year' => $fy, 'closing_date' => $fy.'-12-31',
                'status' => 'draft',
                'total_revenue' => round($revenue, 2), 'total_expense' => round($expense, 2),
                'net_income' => $net,
                'retained_earnings_before' => round($prevAfter, 2),
                'retained_earnings_after' => round($prevAfter + $net, 2),
                'notes' => 'مسودة إقفال السنة المالية – بانتظار مراجعة المحاسب',
                'closed_by' => $ownerId,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $prevAfter += $net;
        }
    }
}

