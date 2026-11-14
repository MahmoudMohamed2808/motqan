<?php

namespace Database\Seeders;

use App\Enums\AccountType;
use App\Enums\MerchantPaymentAccountType;
use App\Enums\NormalBalance;
use App\Enums\StockMovementType;
use App\Models\Account;
use App\Models\Team;
use App\Support\ChartAccountCodes;
use Database\Seeders\Concerns\BulkSeeding;
use Database\Seeders\Data\EgyptianCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/*
| Step 3/10 – Per-team masters: payment accounts, suppliers, distributors,
| products (+ variants), with sub-ledger leaves appended under
| 1220/2110/2115 using exact nested-set math, account_id backfilled,
| and opening-balance journals (Dr 1231 / Cr 3001) + movements.
*/
class ArvilMasterSeeder extends Seeder
{
    use BulkSeeding;

    protected function seedOffset(): int
    {
        return 33;
    }

    public function run(): void
    {
        $this->initBulk();
        $vol = config('seeding.volumes');
        $tradeDays = (int) config('seeding.trade_days', 900);

        foreach (Team::all() as $team) {
            DB::transaction(function () use ($team, $vol, $tradeDays) {
                $this->seedTeam($team, $vol, $tradeDays);
            });
            $this->command->info("masters: {$team->slug} OK");
        }
    }

    protected function seedTeam(Team $team, array $vol, int $tradeDays): void
    {
        $tid = $team->id;
        $ownerId = (int) DB::table('team_user')->where('team_id', $tid)->where('role', 'owner')->value('user_id');
        $openingDate = $this->fmt($this->dayAgo($tradeDays + 45, 9, 12));

        // ── Payment accounts ─────────────────────────────────────────────
        $payDefs = array_slice(EgyptianCatalog::PAYMENT_ACCOUNTS, 0, $vol['payment_accounts_per_team']);
        $payRows = [];
        foreach ($payDefs as [$key, $type, $name, $number, $default]) {
            $payRows[] = [
                'team_id' => $tid, 'type' => $type, 'name' => $name,
                'account_number' => $number.'-'.$team->slug,
                'is_active' => true, 'is_default' => $default,
                'created_at' => $openingDate, 'updated_at' => $openingDate,
            ];
        }
        $payIds = $this->chunkInsertIds('merchant_payment_accounts', $payRows);

        // ── Suppliers ────────────────────────────────────────────────────
        $supDefs = array_slice(EgyptianCatalog::SUPPLIERS, 0, $vol['suppliers_per_team']);
        $supRows = [];
        foreach ($supDefs as $i => [$name, $addr]) {
            $supRows[] = [
                'team_id' => $tid, 'name' => $name,
                'phone' => $this->egPhone('sup-'.$tid),
                'email' => 'sup'.($i + 1).'.'.$team->slug.'@example.com',
                'tax_number' => (string) (200000000 + $i * 137913),
                'balance' => 0, 'is_active' => $this->chance(96),
                'created_at' => $openingDate, 'updated_at' => $openingDate,
            ];
        }
        $supIds = $this->chunkInsertIds('suppliers', $supRows);

        // ── Distributors ─────────────────────────────────────────────────
        $govs = ['القاهرة الكبرى', 'الجيزة وفيصل', 'الدلتا', 'الإسكندرية', 'الصعيد', 'مدن القناة', 'الشرقية', 'الجملة المركزي', 'الساحل', 'الوجه القبلي'];
        $disRows = [];
        for ($i = 0; $i < $vol['distributors_per_team']; $i++) {
            $disRows[] = [
                'team_id' => $tid,
                'supplier_id' => $supIds[$i % count($supIds)],
                'name' => 'مندوب '.$govs[$i % count($govs)],
                'phone' => $this->egPhone('dis-'.$tid),
                'contact_info' => EgyptianCatalog::DISTRIBUTOR_NOTES[$i % count(EgyptianCatalog::DISTRIBUTOR_NOTES)],
                'is_active' => $this->chance(96),
                'created_at' => $openingDate, 'updated_at' => $openingDate,
            ];
        }
        $disIds = $this->chunkInsertIds('distributors', $disRows);

        // ── Products (+ variants past catalog size) ──────────────────────
        $catalog = EgyptianCatalog::PRODUCTS;
        $need = $vol['products_per_team'];
        $prodRows = [];
        for ($i = 0; $i < $need; $i++) {
            if ($i < count($catalog)) {
                [$name, $sku, $price, $cost, $unit, $stock, $supIdx] = $catalog[$i];
            } else {
                [$bName, $bSku, $bPrice, $bCost, $unit] = $catalog[$i % count($catalog)];
                $name = $bName.' – عبوة التوفير';
                $sku = $bSku.'-X';
                $price = round($bPrice * 1.8, 2);
                $cost = round($bCost * 1.8, 2);
                $stock = mt_rand(60, 220);
                $supIdx = $i % count($supIds);
            }
            $prodRows[] = [
                'team_id' => $tid,
                'supplier_id' => $supIds[$supIdx % count($supIds)],
                'distributor_id' => $disIds[$i % count($disIds)],
                'name' => $name,
                'sku' => 'ARV-'.$sku,
                'barcode' => '6221003'.str_pad((string) ($tid * 10000 + $i + 1), 6, '0', STR_PAD_LEFT),
                'price' => $price, 'cost' => $cost,
                'stock_quantity' => $stock,
                'unit' => $unit,
                'is_active' => $this->chance(95),
                'description' => 'صنف مصري أصلي – توريد '.$supDefs[$supIdx % count($supDefs)][0],
                'created_at' => $openingDate, 'updated_at' => $openingDate,
            ];
        }
        $prodIds = $this->chunkInsertIds('merchant_products', $prodRows);

        // ── Sub-ledger leaves (nested set append) ────────────────────────
        $payLeaves = [];
        foreach ($payIds as $k => $pid) {
            $isBank = $payDefs[$k][1] === MerchantPaymentAccountType::BANK->value;
            $payLeaves[] = [
                'code' => '122'.str_pad((string) $pid, 4, '0', STR_PAD_LEFT),
                'name' => $payDefs[$k][2].($isBank ? ' — بنك' : ' — بطاقة'),
                'type' => AccountType::ASSET->value, 'normal_balance' => NormalBalance::DEBIT->value,
            ];
        }
        $payAcctIds = $this->appendLeaves($tid, ChartAccountCodes::BANK_AND_PAYMENTS, $payLeaves);
        $this->bulkUpdate('merchant_payment_accounts', 'account_id', array_combine($payIds, $payAcctIds));

        $supLeaves = [];
        foreach ($supIds as $sid) {
            $supLeaves[] = [
                'code' => '2110'.str_pad((string) $sid, 4, '0', STR_PAD_LEFT),
                'name' => $supDefs[array_search($sid, $supIds)][0],
                'type' => AccountType::LIABILITY->value, 'normal_balance' => NormalBalance::CREDIT->value,
            ];
        }
        $supAcctIds = $this->appendLeaves($tid, ChartAccountCodes::SUPPLIERS_PARENT, $supLeaves);
        $this->bulkUpdate('suppliers', 'account_id', array_combine($supIds, $supAcctIds));

        $disLeaves = [];
        foreach ($disIds as $k => $did) {
            $disLeaves[] = [
                'code' => '2115'.str_pad((string) $did, 4, '0', STR_PAD_LEFT),
                'name' => $disRows[$k]['name'],
                'type' => AccountType::LIABILITY->value, 'normal_balance' => NormalBalance::CREDIT->value,
            ];
        }
        $disAcctIds = $this->appendLeaves($tid, ChartAccountCodes::DISTRIBUTORS_PARENT, $disLeaves);
        $this->bulkUpdate('distributors', 'account_id', array_combine($disIds, $disAcctIds));

        // ── Opening journals + movements ─────────────────────────────────
        $codeMap = $this->accountCodeMap($tid);
        $entryNo = $this->maxEntryNumber($tid);
        $entries = [];
        $prodTotals = [];
        foreach ($prodIds as $k => $pid) {
            $total = round($prodRows[$k]['stock_quantity'] * $prodRows[$k]['cost'], 2);
            $prodTotals[$pid] = $total;
            if ($total <= 0) {
                continue;
            }
            $entryNo++;
            $entries[] = [
                'team_id' => $tid,
                'entry_number' => str_pad((string) $entryNo, 7, '0', STR_PAD_LEFT),
                'entry_date' => substr($openingDate, 0, 10),
                'description' => 'إثبات رصيد افتتاحي مخزون — '.$prodRows[$k]['name'],
                'status' => 'posted',
                'reference_type' => 'App\Models\MerchantProduct',
                'reference_id' => $pid,
                'created_by' => $ownerId,
                'posted_at' => $openingDate,
                'created_at' => $openingDate, 'updated_at' => $openingDate,
            ];
        }
        $entryIds = $this->chunkInsertIds('journal_entries', $entries);

        $lines = [];
        $movements = [];
        $e = 0;
        foreach ($prodIds as $k => $pid) {
            if ($prodTotals[$pid] <= 0) {
                continue;
            }
            $jid = $entryIds[$e++];
            $lines[] = ['journal_entry_id' => $jid, 'account_id' => $codeMap[ChartAccountCodes::INVENTORY], 'debit_amount' => $prodTotals[$pid], 'credit_amount' => 0, 'description' => 'رصيد افتتاحي للمنتج', 'created_at' => $openingDate, 'updated_at' => $openingDate];
            $lines[] = ['journal_entry_id' => $jid, 'account_id' => $codeMap[ChartAccountCodes::CAPITAL], 'debit_amount' => 0, 'credit_amount' => $prodTotals[$pid], 'description' => 'رصيد افتتاحي للمنتج', 'created_at' => $openingDate, 'updated_at' => $openingDate];
            $movements[] = [
                'team_id' => $tid, 'merchant_product_id' => $pid,
                'movement_type' => StockMovementType::OPENING_BALANCE->value, 'direction' => 'in',
                'quantity' => $prodRows[$k]['stock_quantity'], 'unit_cost' => $prodRows[$k]['cost'],
                'total_cost' => $prodTotals[$pid],
                'quantity_before' => 0, 'quantity_after' => $prodRows[$k]['stock_quantity'],
                'journal_entry_id' => $jid, 'notes' => 'رصيد افتتاحي عند إنشاء المنتج',
                'created_by' => $ownerId, 'created_at' => $openingDate, 'updated_at' => $openingDate,
            ];
        }
        $this->chunkInsert('journal_lines', $lines);
        $this->chunkInsert('stock_movements', $movements);
    }

    /**
     * Append leaf accounts as last children of $parentCode.
     * @param array<int,array{code:string,name:string,type:string,normal_balance:string}> $leaves
     * @return array<int> account ids in leaf order
     */
    protected function appendLeaves(int $teamId, string $parentCode, array $leaves): array
    {
        if ($leaves === []) {
            return [];
        }
        $parent = Account::where('team_id', $teamId)->where('code', $parentCode)->firstOrFail();
        $r = (int) $parent->_rgt;
        $k = count($leaves);
        $shift = 2 * $k;
        $now = now()->format('Y-m-d H:i:s');

        DB::update('UPDATE `accounts` SET `_lft` = `_lft` + ? WHERE `team_id` = ? AND `_lft` > ?', [$shift, $teamId, $r]);
        DB::update('UPDATE `accounts` SET `_rgt` = `_rgt` + ? WHERE `team_id` = ? AND `_rgt` >= ?', [$shift, $teamId, $r]);

        $rows = [];
        foreach ($leaves as $i => $leaf) {
            $rows[] = [
                'team_id' => $teamId, 'parent_id' => $parent->id,
                'code' => $leaf['code'], 'name' => $leaf['name'],
                'type' => $leaf['type'], 'normal_balance' => $leaf['normal_balance'],
                'is_system' => true, 'is_active' => true,
                '_lft' => $r + 2 * $i, '_rgt' => $r + 2 * $i + 1,
                'created_at' => $now, 'updated_at' => $now,
            ];
        }

        return $this->chunkInsertIds('accounts', $rows);
    }

    /** @return array<string,int> code => account id */
    protected function accountCodeMap(int $teamId): array
    {
        return Account::where('team_id', $teamId)->pluck('id', 'code')->all();
    }

    protected function maxEntryNumber(int $teamId): int
    {
        $max = DB::table('journal_entries')->where('team_id', $teamId)->max('entry_number');

        return $max ? (int) $max : 0;
    }
}

