<?php

namespace Database\Seeders;

use App\Enums\PaymentMethod;
use App\Enums\PaymentTransactionStatus;
use App\Enums\ProductUnit;
use App\Models\Team;
use Database\Seeders\Concerns\BulkSeeding;
use Database\Seeders\Data\ArabicTexts;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/*
| Step 8/10 – Legacy personal-budget domain per team: user merchants,
| wallets, products, orders + items (order total = Σ items), payment
| transactions (only completed move money), account entries with running
| balance_after (order=credit / payment=debit), one cumulative statement
| row per merchant. Balances stay consistent by construction.
*/
class ArvilLegacySeeder extends Seeder
{
    use BulkSeeding;

    protected function seedOffset(): int
    {
        return 88;
    }

    protected int $tid;

    protected array $staff = [];

    protected int $ownerId;

    protected int $txnSeq = 0;

    public function run(): void
    {
        $this->initBulk();
        $vol = config('seeding.volumes');
        $this->txnSeq = $this->maxTxnNumber();

        $teamCount = max(1, Team::count());
        foreach (Team::all() as $team) {
            DB::transaction(function () use ($team, $vol, $teamCount) {
                $this->seedTeam(
                    $team,
                    $vol['merchants_per_team'],
                    $vol['um_products_per_merchant'],
                    (int) round($vol['um_orders'] / $teamCount),
                    (int) round($vol['um_payments'] / $teamCount),
                );
            });
            $this->command->info("legacy: {$team->slug} OK");
        }
    }

    protected function seedTeam(Team $team, int $merchants, int $productsEach, int $orders, int $payments): void
    {
        $this->tid = $team->id;
        $this->ownerId = (int) DB::table('team_user')->where('team_id', $this->tid)->where('role', 'owner')->value('user_id');
        $this->staff = DB::table('team_user')->where('team_id', $this->tid)->pluck('user_id')->all();
        $members = $this->staff !== [] ? $this->staff : [$this->ownerId];
        $usersBag = $this->paretoBag($members);

        $mcats = DB::table('merchant_categories')->where('team_id', $this->tid)->pluck('id')->all();
        $userCats = DB::table('budget_categories')->where('team_id', $this->tid)->get(['id', 'user_id'])->groupBy('user_id');

        // ── Merchants ──────────────────────────────────────────────────
        $mRows = [];
        for ($i = 0; $i < $merchants; $i++) {
            $uid = $this->pick($usersBag);
            $cats = isset($userCats[$uid]) ? $userCats[$uid]->pluck('id')->all() : [];
            $mRows[] = [
                'team_id' => $this->tid, 'user_id' => $uid,
                'name' => 'متجر '.$this->pick(ArabicTexts::UM_PRODUCT_NAMES).' – '.$team->slug.'-'.($i + 1),
                'email' => 'shop'.($i + 1).'.'.$team->slug.'@example.com',
                'phone' => $this->egPhone('um-'.$this->tid),
                'information' => $this->pick(ArabicTexts::UM_MERCHANT_INFOS),
                'is_active' => $this->chance(92),
                'balance' => 0,
                'budget_category_id' => $cats !== [] ? $this->pick($cats) : null,
                'merchant_category_id' => $mcats !== [] ? $this->pick($mcats) : null,
                'created_at' => $this->fmt($this->dayAgo(mt_rand(300, 1000))), 'updated_at' => $this->fmt($this->dayAgo(mt_rand(0, 30))),
            ];
        }
        $mIds = $this->chunkInsertIds('user_merchants', $mRows);
        $merchants_ = [];
        foreach ($mIds as $n => $id) {
            $merchants_[$id] = ['user' => $mRows[$n]['user_id'], 'balance' => 0.0, 'active' => (bool) $mRows[$n]['is_active'], 'pop' => mt_rand(1, 100) <= 20 ? mt_rand(40, 100) : mt_rand(1, 30)];
        }

        // ── Wallets ────────────────────────────────────────────────────
        $banks = ['البنك الأهلي المصري', 'بنك مصر', 'بنك القاهرة', 'البنك التجاري الدولي', 'بنك الإسكندرية'];
        $wRows = [];
        $walletsByMerchant = [];
        foreach ($mIds as $mid) {
            $nw = mt_rand(1, 2);
            for ($w = 0; $w < $nw; $w++) {
                $wRows[] = [
                    'team_id' => $this->tid, 'user_merchant_id' => $mid,
                    'account_name' => DB::table('users')->where('id', $merchants_[$mid]['user'])->value('name'),
                    'bank_account_number' => (string) mt_rand(1000000000000000, 9999999999999999),
                    'bank_name' => $this->pick($banks),
                    'is_active' => $this->chance(95),
                    'created_at' => now(), 'updated_at' => now(),
                    '_mid' => $mid,
                ];
            }
        }
        $wIds = $this->chunkInsertIds('user_merchant_wallets', array_map(fn ($r) => array_diff_key($r, ['_mid' => 1]), $wRows));
        foreach ($wRows as $n => $r) {
            $walletsByMerchant[$r['_mid']][] = $wIds[$n];
        }

        // ── Products ───────────────────────────────────────────────────
        $pRows = [];
        foreach ($mIds as $mid) {
            for ($p = 0; $p < $productsEach; $p++) {
                $base = ArabicTexts::UM_PRODUCT_NAMES[($p + $mid) % count(ArabicTexts::UM_PRODUCT_NAMES)];
                $suffix = $p >= count(ArabicTexts::UM_PRODUCT_NAMES) ? '' : '';
                if ($p >= 24) {
                    $base .= $this->pick([' – موديل 2025', ' – برو', ' – لايت', ' – بلس']);
                }
                $price = round(mt_rand(50, 5000) + mt_rand(0, 99) / 100, 2);
                $pRows[] = [
                    'team_id' => $this->tid, 'user_merchant_id' => $mid,
                    'name' => $base.$suffix,
                    'price' => $price,
                    'barcode' => $this->chance(80) ? '777'.str_pad((string) ($this->tid * 1000000 + $mid * 100 + $p), 10, '0', STR_PAD_LEFT) : null,
                    'brand' => $this->pick(ArabicTexts::UM_BRANDS),
                    'is_active' => $this->chance(93),
                    'created_at' => now(), 'updated_at' => now(),
                    '_mid' => $mid,
                ];
            }
        }
        $prodIds = $this->chunkInsertIds('user_merchant_products', array_map(fn ($r) => array_diff_key($r, ['_mid' => 1]), $pRows));
        $productsByMerchant = [];
        $priceByProduct = [];
        foreach ($pRows as $n => $r) {
            $productsByMerchant[$r['_mid']][] = $prodIds[$n];
            $priceByProduct[$prodIds[$n]] = $r['price'];
        }

        // ── Orders ─────────────────────────────────────────────────────
        $mBag = $this->paretoBag(array_keys($merchants_));
        $orderRows = [];
        for ($i = 0; $i < $orders; $i++) {
            $mid = $this->pick($mBag);
            if (! $merchants_[$mid]['active'] && $this->chance(70)) {
                continue;
            }
            $date = $this->tradeDate(900);
            $orderRows[] = [
                'team_id' => $this->tid, 'user_merchant_id' => $mid,
                'user_id' => $this->pick($usersBag),
                'order_number' => 'ORD-'.$team->slug.'-'.str_pad((string) ($i + 1), 6, '0', STR_PAD_LEFT),
                'note' => $this->chance(30) ? $this->pick(['توصيل للبيت', 'طلب مستعجل', 'هدية', 'فاتورة شهرية']) : null,
                'total_price' => 0, // filled after items
                'created_at' => $this->fmt($date), 'updated_at' => $this->fmt($date),
                '_date' => $date, '_tkey' => $i,
            ];
        }

        // Items per order (total = Σ).
        $itemRows = [];
        foreach ($orderRows as $oi => &$o) {
            $plist = $productsByMerchant[$o['user_merchant_id']];
            $n = mt_rand(1, 4);
            $total = 0.0;
            for ($k = 0; $k < $n; $k++) {
                $pid = $this->pick($plist);
                $qty = mt_rand(1, 6);
                $price = $priceByProduct[$pid];
                $lineTotal = round($qty * $price, 2);
                $total += $lineTotal;
                $itemRows[] = [
                    'team_id' => $this->tid, '_order' => $oi,
                    'user_merchant_product_id' => $pid,
                    'unit' => $this->pick(array_map(fn ($c) => $c->value, ProductUnit::cases())),
                    'quantity' => $qty, 'price' => $price, 'total_price' => $lineTotal,
                    'created_at' => $o['created_at'], 'updated_at' => $o['updated_at'],
                ];
            }
            $o['total_price'] = round($total, 2);
        }
        unset($o);
        $cleanOrders = array_map(fn ($r) => array_diff_key($r, ['_date' => 1, '_tkey' => 1]), $orderRows);
        $orderIds = $this->chunkInsertIds('user_merchant_orders', $cleanOrders);
        foreach ($itemRows as &$ir) {
            $ir['user_merchant_order_id'] = $orderIds[$ir['_order']];
            unset($ir['_order']);
        }
        unset($ir);
        $this->chunkInsert('user_merchant_order_items', $itemRows);

        // ── Payments ───────────────────────────────────────────────────
        // Phase 1 balances from orders (chronological per merchant not needed for final).
        foreach ($orderRows as $oi => $o) {
            $merchants_[$o['user_merchant_id']]['balance'] = round($merchants_[$o['user_merchant_id']]['balance'] + $o['total_price'], 2);
        }
        $payCandidates = array_keys(array_filter($merchants_, fn ($m) => $m['balance'] > 0));
        shuffle($payCandidates);
        $payRows = [];
        $done = 0;
        foreach ($payCandidates as $mid) {
            if ($done >= $payments) {
                break;
            }
            $n = mt_rand(1, 3);
            for ($k = 0; $k < $n && $done < $payments; $k++) {
                $bal = $merchants_[$mid]['balance'];
                if ($bal <= 0) {
                    break;
                }
                $amount = round($bal * (mt_rand(30, 100) / 100), 2);
                if ($amount < 5) {
                    continue;
                }
                $status = $this->wpick([['completed', 70], ['pending', 15], ['failed', 8], ['cancelled', 7]]);
                $this->txnSeq++;
                $payRows[] = [
                    'team_id' => $this->tid,
                    'user_id' => $merchants_[$mid]['user'],
                    'user_merchant_id' => $mid,
                    'user_merchant_wallet_id' => $this->pick($walletsByMerchant[$mid]),
                    'transaction_number' => 'TXN-'.str_pad((string) $this->txnSeq, 8, '0', STR_PAD_LEFT),
                    'amount' => $amount,
                    'payment_method' => $this->pick(array_map(fn ($c) => $c->value, PaymentMethod::cases())),
                    'status' => $status,
                    'reference_number' => $this->chance(40) ? 'REF-'.mt_rand(100000, 999999) : null,
                    'payment_date' => $this->tradeDate(600)->format('Y-m-d'),
                    'created_at' => now(), 'updated_at' => now(),
                    '_mid' => $mid,
                ];
                if ($status === 'completed') {
                    $merchants_[$mid]['balance'] = round($bal - $amount, 2);
                }
                $done++;
            }
        }
        $payIds = $this->chunkInsertIds('user_merchant_payment_transactions', array_map(fn ($r) => array_diff_key($r, ['_mid' => 1]), $payRows));

        // ── Entries (chronological per merchant) ───────────────────────
        $events = [];
        foreach ($orderRows as $oi => $o) {
            $events[] = ['mid' => $o['user_merchant_id'], 'date' => $o['_date'], 'kind' => 'order', 'oidx' => $oi];
        }
        foreach ($payRows as $pi => $p) {
            if ($p['status'] !== 'completed') {
                continue;
            }
            $events[] = ['mid' => $p['user_merchant_id'], 'date' => $p['payment_date'].' 12:00:00', 'kind' => 'pay', 'pidx' => $pi];
        }
        usort($events, fn ($a, $b) => strcmp((string) $a['date'], (string) $b['date']));

        $entryNo = $this->maxUmEntryNumber();
        $entryRows = [];
        $running = [];
        $lastEvent = [];
        foreach ($events as $ev) {
            $mid = $ev['mid'];
            $running[$mid] ??= 0.0;
            if ($ev['kind'] === 'order') {
                $o = $orderRows[$ev['oidx']];
                $running[$mid] = round($running[$mid] + $o['total_price'], 2);
                $entryNo++;
                $entryRows[] = [
                    'team_id' => $this->tid, 'user_id' => $o['user_id'], 'user_merchant_id' => $mid,
                    'entry_number' => 'UME-'.str_pad((string) $entryNo, 7, '0', STR_PAD_LEFT),
                    'entry_type' => 'credit', 'amount' => $o['total_price'],
                    'debit_amount' => 0, 'credit_amount' => $o['total_price'],
                    'description' => "قيد طلب رقم {$o['order_number']} بقيمة ".number_format($o['total_price'], 2).' جنيه',
                    'reference_type' => 'App\Models\UserMerchantOrder', 'reference_id' => $orderIds[$ev['oidx']],
                    'balance_after' => $running[$mid],
                    'entry_date' => substr($o['created_at'], 0, 10),
                    'created_by' => $this->pick($this->staff),
                    'created_at' => $o['created_at'], 'updated_at' => $o['updated_at'],
                ];
                $lastEvent[$mid] = ['order', $orderIds[$ev['oidx']], $o['created_at']];
            } else {
                $p = $payRows[$ev['pidx']];
                $running[$mid] = round($running[$mid] - $p['amount'], 2);
                $entryNo++;
                $entryRows[] = [
                    'team_id' => $this->tid, 'user_id' => $p['user_id'], 'user_merchant_id' => $mid,
                    'entry_number' => 'UME-'.str_pad((string) $entryNo, 7, '0', STR_PAD_LEFT),
                    'entry_type' => 'debit', 'amount' => $p['amount'],
                    'debit_amount' => $p['amount'], 'credit_amount' => 0,
                    'description' => "قيد دفعة {$p['transaction_number']} بقيمة ".number_format($p['amount'], 2).' جنيه',
                    'reference_type' => 'App\Models\UserMerchantPaymentTransaction', 'reference_id' => $payIds[$ev['pidx']],
                    'balance_after' => $running[$mid],
                    'entry_date' => $p['payment_date'],
                    'created_by' => $this->pick($this->staff),
                    'created_at' => $p['created_at'], 'updated_at' => $p['updated_at'],
                ];
                $lastEvent[$mid] = ['payment', $payIds[$ev['pidx']], $p['created_at']];
            }
        }
        $this->chunkInsert('user_merchant_account_entries', $entryRows);

        // ── One cumulative statement per merchant ──────────────────────
        $orderSum = [];
        foreach ($orderRows as $o) {
            $orderSum[$o['user_merchant_id']] = round(($orderSum[$o['user_merchant_id']] ?? 0) + $o['total_price'], 2);
        }
        $paySum = [];
        foreach ($payRows as $p) {
            if ($p['status'] === 'completed') {
                $paySum[$p['user_merchant_id']] = round(($paySum[$p['user_merchant_id']] ?? 0) + $p['amount'], 2);
            }
        }
        $stRows = [];
        foreach ($mIds as $mid) {
            $credit = $orderSum[$mid] ?? 0;
            $debit = $paySum[$mid] ?? 0;
            $le = $lastEvent[$mid] ?? null;
            $stRows[] = [
                'team_id' => $this->tid,
                'user_id' => $merchants_[$mid]['user'],
                'user_merchant_id' => $mid,
                'debit_amount' => $debit, 'credit_amount' => $credit,
                'balance' => round($credit - $debit, 2),
                'transaction_type' => $le ? $le[0] : 'order',
                'reference_type' => $le ? ($le[0] === 'order' ? 'App\Models\UserMerchantOrder' : 'App\Models\UserMerchantPaymentTransaction') : null,
                'reference_id' => $le ? $le[1] : null,
                'description' => 'كشف حساب مجمع – '.$mRows[array_search($mid, $mIds)]['name'],
                'transaction_date' => $le ? substr($le[2], 0, 10) : now()->format('Y-m-d'),
                'created_at' => now(), 'updated_at' => now(),
            ];
        }
        $this->chunkInsert('user_merchant_account_statements', $stRows);

        $balMap = [];
        foreach ($merchants_ as $mid => $m) {
            $balMap[$mid] = ['balance' => round($m['balance'], 2)];
        }
        $this->bulkUpdateMany('user_merchants', $balMap);
        $this->command->info('legacy merchants: '.count($mIds).', orders: '.count($orderIds).', payments: '.count($payIds));
    }

    /** Pareto bag: 20% of ids fill ~60% of picks. */
    protected function paretoBag(array $ids): array
    {
        shuffle($ids);
        $hot = array_slice($ids, 0, max(1, (int) (count($ids) * 0.2)));
        $bag = [];
        foreach ($ids as $id) {
            $bag[] = $id;
        }
        for ($i = 0; $i < count($ids) * 3; $i++) {
            $bag[] = $this->pick($hot);
        }

        return $bag;
    }

    protected function maxTxnNumber(): int
    {
        $max = DB::table('user_merchant_payment_transactions')->max(DB::raw('CAST(SUBSTRING(transaction_number, 5) AS UNSIGNED)'));

        return (int) $max;
    }

    protected function maxUmEntryNumber(): int
    {
        $max = DB::table('user_merchant_account_entries')->where('team_id', $this->tid)->max(DB::raw('CAST(SUBSTRING(entry_number, 5) AS UNSIGNED)'));

        return (int) $max;
    }
}

