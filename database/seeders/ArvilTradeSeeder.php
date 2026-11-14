<?php

namespace Database\Seeders;

use App\Enums\RefundMethod;
use App\Enums\SalePaymentType;
use App\Enums\StockMovementType;
use App\Models\Account;
use App\Models\Team;
use App\Support\ChartAccountCodes;
use Database\Seeders\Concerns\BulkSeeding;
use Database\Seeders\Data\ArabicTexts;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/*
| Step 5/10 – Chronological trade per team: purchases, sales, customer
| payments, returns/exchanges — with balanced journals and running ledgers.
|
| Journal patterns replicate PosSaleService / PosReturnService exactly, so
| every entry balances and stock/balances/returnables stay consistent.
| Entry/sale/return numbers are assigned in date order at flush time.
*/
class ArvilTradeSeeder extends Seeder
{
    use BulkSeeding;

    protected function seedOffset(): int
    {
        return 55;
    }

    // Per-team runtime state.
    protected int $tid;

    protected array $codeMap = [];

    protected array $products = [];   // id => [price,cost,stock,unit,name,active,pop]

    protected array $customers = [];  // id => [balance,credit,active,name,pop,lastSale]

    protected array $suppliers = [];  // id => [balance,account_id,active]

    protected array $payAccts = [];   // [{id,type}]

    protected array $staff = [];

    protected int $ownerId;

    protected int $tradeDays;

    protected int $entrySeq = 0;      // temp entry keys

    protected array $entries = [];    // tkey => row(+refTemp)

    protected array $lines = [];      // rows with tkey

    protected array $movements = [];  // rows with tkey|null

    protected array $saleItems = [];  // saleTemp => [{itemTemp,product,qty,price,cost,returned}]

    public function run(): void
    {
        $this->initBulk();
        $vol = config('seeding.volumes');
        $this->tradeDays = (int) config('seeding.trade_days', 900);

        foreach (Team::all() as $team) {
            DB::transaction(function () use ($team, $vol) {
                $this->seedTeam($team, $vol);
            });
            $this->command->info("trade: {$team->slug} OK");
        }
    }

    protected function seedTeam(Team $team, array $vol): void
    {
        $this->tid = $team->id;
        $this->entries = [];
        $this->lines = [];
        $this->movements = [];
        $this->saleItems = [];
        $this->entrySeq = 0;
        // Per-team ledgers must be reset: ids are global but products,
        // customers and suppliers belong to one team.
        $this->products = [];
        $this->customers = [];
        $this->suppliers = [];
        $this->payAccts = [];
        $this->staff = [];
        $this->codeMap = Account::where('team_id', $this->tid)->pluck('id', 'code')->all();

        $this->ownerId = (int) DB::table('team_user')->where('team_id', $this->tid)->where('role', 'owner')->value('user_id');
        $this->staff = DB::table('team_user')->where('team_id', $this->tid)->pluck('user_id')->all();
        if ($this->staff === []) {
            $this->staff = [$this->ownerId];
        }

        foreach (DB::table('merchant_products')->where('team_id', $this->tid)->get() as $p) {
            $this->products[$p->id] = [
                'price' => (float) $p->price, 'cost' => (float) $p->cost,
                'stock' => (float) $p->stock_quantity, 'unit' => $p->unit,
                'name' => $p->name, 'active' => (bool) $p->is_active,
                'pop' => mt_rand(1, 100) <= 20 ? mt_rand(40, 100) : mt_rand(1, 30),
            ];
        }
        foreach (DB::table('merchant_customers')->where('team_id', $this->tid)->get() as $c) {
            $this->customers[$c->id] = [
                'balance' => 0.0, 'credit' => 0.0, 'active' => (bool) $c->is_active,
                'name' => $c->name, 'pop' => mt_rand(1, 100) <= 20 ? mt_rand(40, 100) : mt_rand(1, 30),
                'lastSale' => null,
            ];
        }
        foreach (DB::table('suppliers')->where('team_id', $this->tid)->get() as $s) {
            $this->suppliers[$s->id] = ['balance' => 0.0, 'account_id' => $s->account_id, 'active' => (bool) $s->is_active];
        }
        $this->payAccts = DB::table('merchant_payment_accounts')->where('team_id', $this->tid)->get(['id', 'type'])->map(fn ($r) => (array) $r)->all();

        $this->phasePurchases($vol['purchases_per_team']);
        $saleMap = $this->phaseSales($vol['sales_per_team']);
        $this->phasePayments($vol['payments_per_team'], $saleMap);
        $this->phaseReturns($vol['returns_per_team'], $vol['exchanges_per_team'], $saleMap);

        $this->flushEntries();
        $this->flushFinalBalances();
    }

    // ═══════════ Phase A – purchases ═══════════

    protected function phasePurchases(int $count): void
    {
        $pids = $this->weightedIds($this->products, 'pop', true);
        for ($i = 0; $i < $count; $i++) {
            $pid = $this->pick($pids);
            $p = &$this->products[$pid];
            $qty = mt_rand(50, 250);
            $unitCost = round($p['cost'] * (mt_rand(95, 105) / 100), 2);
            $date = $this->tradeDate($this->tradeDays);

            // Weighted-average cost (replicates StockMovementService).
            $newCost = $p['stock'] + $qty > 0
                ? round(($p['stock'] * $p['cost'] + $qty * $unitCost) / ($p['stock'] + $qty), 4)
                : $p['cost'];
            $before = $p['stock'];
            $p['stock'] += $qty;
            $p['cost'] = $newCost;

            $total = round($qty * $unitCost, 2);
            $onAccount = $this->chance(45);
            $supId = $this->activeSupplierId();

            $tkey = $this->addEntry($date, 'فاتورة شراء بضاعة – '.$p['name'], 'App\Models\MerchantProduct', $pid);
            $this->lines[] = $this->line($tkey, $this->codeMap[ChartAccountCodes::INVENTORY], $total, 0, 'شراء بضاعة', null, null, $date);
            if ($onAccount && $supId) {
                $s = &$this->suppliers[$supId];
                $s['balance'] = round($s['balance'] + $total, 2);
                $this->lines[] = $this->line($tkey, $s['account_id'], 0, $total, 'مستحق للمورد', 'App\Models\Supplier', $supId, $date);
            } else {
                $this->lines[] = $this->line($tkey, $this->codeMap[ChartAccountCodes::CASH_MAIN], 0, $total, 'سداد نقدي للمورد', null, null, $date);
            }
            $this->movements[] = $this->movement($pid, StockMovementType::PURCHASE, $qty, $unitCost, $before, $p['stock'], null, null, 'توريد دوري من المورد', $date);
        }
    }

    // ═══════════ Phase B – sales ═══════════
    // Returns temp sale map for later phases.

    protected function phaseSales(int $count): array
    {
        $pids = $this->weightedIds($this->products, 'pop', true);
        $cids = $this->weightedIds($this->customers, 'pop', true);
        $sales = [];
        $items = [];

        for ($i = 0; $i < $count; $i++) {
            $date = $this->tradeDate($this->tradeDays);
            $type = $this->wpick([[SalePaymentType::CASH->value, 55], [SalePaymentType::CREDIT->value, 23], [SalePaymentType::PARTIAL->value, 22]]);

            $customerId = null;
            if ($type !== SalePaymentType::CASH->value) {
                $customerId = $this->activeCustomer($cids);
                if (! $customerId) {
                    continue;
                }
            } elseif ($this->chance(30)) {
                $customerId = $this->activeCustomer($cids);
            }

            // Lines.
            $lineCount = (int) round((mt_rand(1, 5) + mt_rand(1, 5)) / 2);
            $chosen = [];
            $saleLines = [];
            for ($l = 0; $l < $lineCount; $l++) {
                $pid = $this->pick($pids);
                if (isset($chosen[$pid]) || ! $this->products[$pid]['active']) {
                    continue;
                }
                $chosen[$pid] = true;
                $p = $this->products[$pid];
                $qty = in_array($p['unit'], ['كيلو', 'كيلو غرام'], true) ? mt_rand(1, 6) / 2 : mt_rand(1, 6);
                $saleLines[] = ['product' => $pid, 'qty' => $qty];
            }
            if ($saleLines === []) {
                continue;
            }

            // NOTE: stock top-ups run at processing time (date-ordered loop
            // below), when the running ledger actually moves.

            $total = 0.0;
            foreach ($saleLines as &$ln) {
                $p = $this->products[$ln['product']];
                $ln['price'] = $p['price'];
                $ln['cost'] = $p['cost'];
                $total += $ln['qty'] * $ln['price'];
            }
            unset($ln);
            $total = round($total, 2);

            $creditApplied = 0.0;
            if ($customerId && $this->customers[$customerId]['credit'] > 0 && $this->chance(30)) {
                $creditApplied = round(min($this->customers[$customerId]['credit'], $total * 0.5), 2);
                $this->customers[$customerId]['credit'] = round($this->customers[$customerId]['credit'] - $creditApplied, 2);
            }

            [$method, $payId, $ref] = $this->paymentChoice();
            $remaining = round($total - $creditApplied, 2);
            $paid = 0.0;
            $credit = 0.0;
            if ($type === SalePaymentType::CASH->value) {
                $paid = $remaining;
            } elseif ($type === SalePaymentType::CREDIT->value) {
                $credit = $remaining;
            } else {
                $paid = round($remaining * (mt_rand(30, 60) / 100), 2);
                $credit = round($remaining - $paid, 2);
            }

            $sales[] = [
                'tkey' => $i,
                'team_id' => $this->tid,
                'merchant_customer_id' => $customerId,
                'total_amount' => $total,
                'paid_amount' => $paid,
                'credit_amount' => $credit,
                'customer_credit_applied' => $creditApplied,
                'payment_type' => $type,
                'payment_method' => $type === SalePaymentType::CREDIT->value ? null : $method,
                'merchant_payment_account_id' => $type === SalePaymentType::CREDIT->value ? null : $payId,
                'payment_reference' => $type === SalePaymentType::CREDIT->value ? null : $ref,
                'status' => 'completed',
                'notes' => $this->chance(45) ? $this->pick(ArabicTexts::SALE_NOTES) : null,
                'sold_by' => $this->pick($this->staff),
                'created_at' => $this->fmt($date), 'updated_at' => $this->fmt($date),
                '_date' => $date, '_lines' => $saleLines, '_customer' => $customerId,
                '_method' => $method, '_pay' => $payId,
            ];
        }

        // Date-order sale numbers, then insert.
        usort($sales, fn ($a, $b) => $a['_date'] <=> $b['_date']);
        $saleNo = $this->maxSaleNumber();
        $saleRows = [];
        foreach ($sales as $s) {
            $saleNo++;
            $s['sale_number'] = str_pad((string) $saleNo, 7, '0', STR_PAD_LEFT);
            $saleRows[] = $s;
        }
        $cleanRows = array_map(fn ($s) => array_diff_key($s, array_flip(['tkey', '_date', '_lines', '_customer', '_method', '_pay'])), $saleRows);
        $saleIds = $this->chunkInsertIds('pos_sales', $cleanRows);

        // Items + movements + journals.
        $itemRows = [];
        $saleMap = []; // temp tkey => [id, paid, credit, customer, type, method, pay, cashRefunded, recvReduced, returnedMerch, date]
        foreach ($saleRows as $n => $s) {
            $saleId = $saleIds[$n];
            $saleMap[$s['tkey']] = [
                'id' => $saleId, 'paid' => $s['paid_amount'], 'credit' => $s['credit_amount'],
                'customer' => $s['merchant_customer_id'], 'type' => $s['payment_type'],
                'method' => $s['_method'], 'pay' => $s['_pay'],
                'cashRefunded' => 0.0, 'recvReduced' => 0.0, 'returnedMerch' => 0.0,
                'date' => $s['_date'], 'total' => $s['total_amount'], 'applied' => $s['customer_credit_applied'],
            ];
            foreach ($s['_lines'] as $li => $ln) {
                // Guarantee availability at processing time (chronological),
                // refreshing cost in case a top-up repriced the product.
                $this->ensureStock($ln['product'], $ln['qty'], $s['_date']);
                $p = &$this->products[$ln['product']];
                $s['_lines'][$li]['cost'] = $p['cost'];
                $ln['cost'] = $p['cost'];
                $before = $p['stock'];
                $p['stock'] = round($p['stock'] - $ln['qty'], 2);
                $lineTotal = round($ln['qty'] * $ln['price'], 2);
                $itemRows[] = [
                    'saleTemp' => $s['tkey'], 'lineIdx' => $li,
                    'pos_sale_id' => $saleId,
                    'merchant_product_id' => $ln['product'],
                    'product_name' => $p['name'],
                    'quantity' => $ln['qty'],
                    'unit_price' => $ln['price'],
                    'total' => $lineTotal,
                    'created_at' => $this->fmt($s['_date']), 'updated_at' => $this->fmt($s['_date']),
                ];
                $this->movements[] = $this->movement($ln['product'], StockMovementType::SALE, $ln['qty'], $ln['cost'], $before, $p['stock'], 'App\Models\PosSale', $saleId, null, $s['_date']);
                unset($p);
            }

            // Revenue journal.
            $cust = $s['merchant_customer_id'] ? $this->customers[$s['merchant_customer_id']] : null;
            $tkey = $this->addEntry($s['_date'], 'بيع رقم '.$s['sale_number'], 'App\Models\PosSale', $saleId);
            $d = $this->fmt($s['_date']);
            if ($s['customer_credit_applied'] > 0) {
                $this->lines[] = $this->line($tkey, $this->codeMap[ChartAccountCodes::CUSTOMER_PREPAID], $s['customer_credit_applied'], 0, 'استخدام رصيد عميل مسبق', 'App\Models\MerchantCustomer', $s['merchant_customer_id'], $s['_date']);
            }
            if ($s['payment_type'] === SalePaymentType::CASH->value) {
                if ($s['paid_amount'] > 0) {
                    $this->lines[] = $this->line($tkey, $this->cashLeaf($s['_method'], $s['_pay']), $s['paid_amount'], 0, 'تحصيل بيع', null, null, $s['_date']);
                }
                $this->lines[] = $this->line($tkey, $this->codeMap[ChartAccountCodes::SALES_REVENUE], 0, $s['total_amount'], 'إيرادات مبيعات', null, null, $s['_date']);
            } elseif ($s['payment_type'] === SalePaymentType::CREDIT->value) {
                if ($s['credit_amount'] > 0) {
                    $this->lines[] = $this->line($tkey, $this->customerLeaf($s['merchant_customer_id']), $s['credit_amount'], 0, 'ذمم مدينة', 'App\Models\MerchantCustomer', $s['merchant_customer_id'], $s['_date']);
                    $this->customers[$s['merchant_customer_id']]['balance'] = round($this->customers[$s['merchant_customer_id']]['balance'] + $s['credit_amount'], 2);
                }
                $this->lines[] = $this->line($tkey, $this->codeMap[ChartAccountCodes::SALES_REVENUE], 0, $s['total_amount'], 'إيرادات مبيعات', null, null, $s['_date']);
            } else {
                if ($s['paid_amount'] > 0) {
                    $this->lines[] = $this->line($tkey, $this->cashLeaf($s['_method'], $s['_pay']), $s['paid_amount'], 0, 'تحصيل جزئي', null, null, $s['_date']);
                }
                if ($s['credit_amount'] > 0) {
                    $this->lines[] = $this->line($tkey, $this->customerLeaf($s['merchant_customer_id']), $s['credit_amount'], 0, 'ذمم مدينة جزئية', 'App\Models\MerchantCustomer', $s['merchant_customer_id'], $s['_date']);
                    $this->customers[$s['merchant_customer_id']]['balance'] = round($this->customers[$s['merchant_customer_id']]['balance'] + $s['credit_amount'], 2);
                }
                $this->lines[] = $this->line($tkey, $this->codeMap[ChartAccountCodes::SALES_REVENUE], 0, $s['total_amount'], 'إيرادات مبيعات', null, null, $s['_date']);
            }

            // COGS journal.
            $cogs = 0.0;
            foreach ($s['_lines'] as $ln) {
                $cogs += $ln['qty'] * $ln['cost'];
            }
            $cogs = round($cogs, 2);
            if ($cogs > 0) {
                $t2 = $this->addEntry($s['_date'], 'تكلفة بضائع مباعة — بيع '.$s['sale_number'], 'App\Models\PosSale', $saleId);
                $this->lines[] = $this->line($t2, $this->codeMap[ChartAccountCodes::COGS], $cogs, 0, 'تكلفة البضائع المباعة', null, null, $s['_date']);
                $this->lines[] = $this->line($t2, $this->codeMap[ChartAccountCodes::INVENTORY], 0, $cogs, 'صرف مخزون', null, null, $s['_date']);
            }

            if ($s['merchant_customer_id']) {
                $this->customers[$s['merchant_customer_id']]['lastSale'] = $s['_date'];
            }
            unset($d, $cust);
        }

        $itemIds = $this->chunkInsertIds('pos_sale_items', array_map(fn ($r) => array_diff_key($r, ['saleTemp' => 1, 'lineIdx' => 1]), $itemRows));
        foreach ($itemRows as $n => $r) {
            $this->saleItems[$r['saleTemp']][$r['lineIdx']] = [
                'id' => $itemIds[$n], 'product' => $r['merchant_product_id'],
                'qty' => $r['quantity'], 'price' => $r['unit_price'], 'returned' => 0.0,
            ];
        }

        $this->command->info('sales: '.count($saleIds).' ('.count($itemIds).' items)');
        ksort($saleMap);

        return $saleMap;
    }

    // ═══════════ Phase C – customer payments ═══════════

    protected function phasePayments(int $count, array $saleMap): void
    {
        $debtors = array_keys(array_filter($this->customers, fn ($c) => $c['balance'] > 0 && $c['active']));
        shuffle($debtors);
        $payRows = [];
        $done = 0;

        foreach ($debtors as $cid) {
            if ($done >= $count) {
                break;
            }
            $c = &$this->customers[$cid];
            $n = mt_rand(1, 3);
            for ($k = 0; $k < $n && $done < $count; $k++) {
                if ($c['balance'] <= 0) {
                    break;
                }
                $overpay = $this->chance(15);
                $amount = $overpay
                    ? round($c['balance'] + mt_rand(50, 500), 2)
                    : round($c['balance'] * (mt_rand(30, 100) / 100), 2);
                if ($amount < 5) {
                    continue;
                }
                $base = $c['lastSale'] ?? $this->dayAgo(mt_rand(30, 300));
                $date = min(now($this->tz), (clone $base)->addDays(mt_rand(1, 90))->setTime(mt_rand(9, 22), mt_rand(0, 59)));
                $done += $this->emitPayment($cid, $amount, $date, false, $payRows);
            }
        }

        // Prepaid-only top-ups.
        $cids = array_keys(array_filter($this->customers, fn ($c) => $c['active']));
        shuffle($cids);
        foreach ($cids as $cid) {
            if ($done >= $count || ! $this->chance(30)) {
                continue;
            }
            $done += $this->emitPayment($cid, mt_rand(200, 2000), $this->tradeDate((int) ($this->tradeDays / 2)), true, $payRows);
        }

        usort($payRows, fn ($a, $b) => $a['_date'] <=> $b['_date']);
        $clean = array_map(fn ($r) => array_diff_key($r, ['_date' => 1, '_tkey' => 1]), $payRows);
        $ids = $this->chunkInsertIds('merchant_customer_payments', $clean);
        foreach ($payRows as $n => $r) {
            $this->resolveEntryRef($r['_tkey'], 'App\Models\MerchantCustomerPayment', $ids[$n]);
        }
        $this->command->info('payments: '.count($ids));
    }

    /** @param array $payRows collects rows (with _date/_tkey) */
    protected function emitPayment(int $cid, float $amount, \Carbon\Carbon $date, bool $prepaidOnly, array &$payRows): int
    {
        $c = &$this->customers[$cid];
        $applied = $prepaidOnly ? 0.0 : round(min($amount, $c['balance']), 2);
        $surplus = round($amount - $applied, 2);

        [$method, $payId, $ref] = $this->paymentChoice();
        $payRows[] = [
            'team_id' => $this->tid,
            'merchant_customer_id' => $cid,
            'merchant_payment_account_id' => $method === 'cash' ? null : $payId,
            'payment_method' => $method,
            'amount' => $amount,
            'applied_to_balance' => $applied,
            'surplus_to_credit' => $surplus,
            'reference_number' => $ref,
            'notes' => $prepaidOnly ? $this->pick(['دفعة مقدمة – رصيد فائض', 'عربون بضاعة']) : $this->pick(ArabicTexts::PAYMENT_NOTES),
            'received_by' => $this->pick($this->staff),
            'created_at' => $this->fmt($date), 'updated_at' => $this->fmt($date),
            '_date' => $date, '_tkey' => null,
        ];
        $idx = count($payRows) - 1;

        $tkey = $this->addEntry($date, 'سداد عميل: '.$c['name'], 'App\Models\MerchantCustomerPayment', null);
        $payRows[$idx]['_tkey'] = $tkey;
        $this->lines[] = $this->line($tkey, $this->cashLeaf($method, $payId), $amount, 0, 'تحصيل من العميل', null, null, $date);
        if ($applied > 0) {
            $this->lines[] = $this->line($tkey, $this->customerLeaf($cid), 0, $applied, 'سداد ذمم العميل', 'App\Models\MerchantCustomer', $cid, $date);
        }
        if ($surplus > 0) {
            $this->lines[] = $this->line($tkey, $this->codeMap[ChartAccountCodes::CUSTOMER_PREPAID], 0, $surplus, 'رصيد فائض للعميل (دفعة مقدمة)', 'App\Models\MerchantCustomer', $cid, $date);
        }

        $c['balance'] = round($c['balance'] - $applied, 2);
        $c['credit'] = round($c['credit'] + $surplus, 2);

        return 1;
    }

    // ═══════════ Phase D – returns & exchanges ═══════════

    protected function phaseReturns(int $returnsCount, int $exchangesCount, array &$saleMap): void
    {
        $keys = array_keys($saleMap);
        shuffle($keys);
        $retRows = [];
        $done = 0;

        foreach ($keys as $sk) {
            if ($done >= $returnsCount) {
                break;
            }
            $s = &$saleMap[$sk];
            if (empty($this->saleItems[$sk])) {
                continue;
            }
            // Pick a line with returnable qty.
            $candidates = [];
            foreach ($this->saleItems[$sk] as $li => $it) {
                if ($it['qty'] - $it['returned'] >= 1) {
                    $candidates[] = $li;
                }
            }
            if ($candidates === []) {
                continue;
            }
            $li = $this->pick($candidates);
            $it = &$this->saleItems[$sk][$li];
            $qty = min($it['qty'] - $it['returned'], mt_rand(1, 2));
            $value = round($qty * $it['price'], 2);

            // Settlement caps (mirror PosSaleReturnSettlementService).
            $method = match ($s['type']) {
                SalePaymentType::CREDIT->value => RefundMethod::REDUCE_RECEIVABLE->value,
                SalePaymentType::PARTIAL->value => RefundMethod::SPLIT_SETTLEMENT->value,
                default => $this->chance(80) ? RefundMethod::CASH->value : RefundMethod::CREDIT_NOTE->value,
            };
            if ($method === RefundMethod::CREDIT_NOTE->value && ! $s['customer']) {
                $method = RefundMethod::CASH->value;
            }
            $value = $this->capReturnValue($s, $method, $value);
            if ($value <= 0) {
                continue;
            }
            $qty = min($qty, $value / $it['price']);
            $qty = floor($qty * 100) / 100;
            if ($qty <= 0) {
                continue;
            }
            $value = round($qty * $it['price'], 2);

            $voided = $this->chance(3);
            $date = min(now($this->tz), (clone $s['date'])->addDays(mt_rand(1, 10))->setTime(mt_rand(10, 22), mt_rand(0, 59)));
            $damaged = $this->chance(15);
            $cost = $this->products[$it['product']]['cost'];

            // SPLIT_SETTLEMENT needs the exact service allocation (receivable + cash).
            $recv = 0.0;
            $cash = 0.0;
            if ($method === RefundMethod::CASH->value) {
                $cash = $value;
            } elseif ($method === RefundMethod::REDUCE_RECEIVABLE->value) {
                $recv = $value;
            } elseif ($method === RefundMethod::SPLIT_SETTLEMENT->value) {
                [$splitQty, $value, $recv, $cash] = $this->fitSplitQty($s, $it, $qty, $value);
                if ($splitQty <= 0) {
                    continue;
                }
                $qty = $splitQty;
            }

            // Apply ledger effects NOW so subsequent picks validate against
            // current balances/stock (chronological processing).
            $retBefore = null;
            $retAfter = null;
            $woBefore = null;
            $woAfter = null;
            if (! $voided) {
                $it['returned'] = round($it['returned'] + $qty, 2);
                $s['returnedMerch'] = round($s['returnedMerch'] + $value, 2);
                $rp = &$this->products[$it['product']];
                $retBefore = $rp['stock'];
                $rp['stock'] = round($rp['stock'] + $qty, 2);
                $retAfter = $rp['stock'];
                if ($damaged) {
                    $woBefore = $rp['stock'];
                    $rp['stock'] = round($rp['stock'] - $qty, 2);
                    $woAfter = $rp['stock'];
                }
                unset($rp);
                if ($method === RefundMethod::CREDIT_NOTE->value && $s['customer']) {
                    $this->customers[$s['customer']]['credit'] = round($this->customers[$s['customer']]['credit'] + $value, 2);
                }
                if ($recv > 0 && $s['customer']) {
                    $this->customers[$s['customer']]['balance'] = round($this->customers[$s['customer']]['balance'] - $recv, 2);
                    $s['recvReduced'] = round($s['recvReduced'] + $recv, 2);
                }
                if ($method === RefundMethod::CASH->value || $method === RefundMethod::SPLIT_SETTLEMENT->value) {
                    $s['cashRefunded'] = round($s['cashRefunded'] + $cash, 2);
                }
            }

            $retRows[] = [
                'team_id' => $this->tid,
                'pos_sale_id' => $s['id'],
                'return_type' => 'return',
                'refund_method' => $method,
                'returned_amount' => $value,
                'exchange_amount' => 0, 'price_difference' => 0,
                'refunded_to_customer' => $cash,
                'receivable_reduction_amount' => $recv,
                'charged_to_customer' => 0,
                'credit_note_amount' => $method === RefundMethod::CREDIT_NOTE->value ? $value : 0,
                'status' => $voided ? 'voided' : 'completed',
                'notes' => $this->pick(ArabicTexts::RETURN_NOTES),
                'processed_by' => $this->pick($this->staff),
                'created_at' => $this->fmt($date), 'updated_at' => $this->fmt($date),
                '_date' => $date, '_tkey' => null, '_sale' => $sk, '_line' => $li,
                '_qty' => $qty, '_damaged' => $damaged, '_cost' => $cost,
                '_inType' => StockMovementType::SALE_RETURN->value,
                '_retBefore' => $retBefore, '_retAfter' => $retAfter,
                '_woBefore' => $woBefore, '_woAfter' => $woAfter,
            ];
            unset($it, $s);
            $done++;
        }

        // Exchanges on cash sales.
        shuffle($keys);
        $doneEx = 0;
        $pids = array_keys($this->products);
        foreach ($keys as $sk) {
            if ($doneEx >= $exchangesCount) {
                break;
            }
            $s = &$saleMap[$sk];
            if ($s['type'] !== SalePaymentType::CASH->value || empty($this->saleItems[$sk])) {
                continue;
            }
            $li = array_key_first($this->saleItems[$sk]);
            $it = &$this->saleItems[$sk][$li];
            if ($it['qty'] - $it['returned'] < 1) {
                continue;
            }
            $alt = $this->pick($pids);
            if ($alt === $it['product'] || $this->products[$alt]['stock'] < 1 || ! $this->products[$alt]['active']) {
                continue;
            }
            $altP = $this->products[$alt];
            $date = min(now($this->tz), (clone $s['date'])->addDays(mt_rand(1, 7))->setTime(mt_rand(10, 22), mt_rand(0, 59)));
            $exValue = round($altP['price'], 2);
            $retValue = round($it['price'], 2);
            $diff = round($exValue - $retValue, 2);

            // Apply ledger effects now (returnable consumed, stock moved).
            $it['returned'] = round($it['returned'] + 1, 2);
            $s['returnedMerch'] = round($s['returnedMerch'] + $retValue, 2);
            $rp = &$this->products[$it['product']];
            $retBefore = $rp['stock'];
            $rp['stock'] = round($rp['stock'] + 1, 2);
            $retAfter = $rp['stock'];
            unset($rp);
            $altRef = &$this->products[$alt];
            $altBefore = $altRef['stock'];
            $altRef['stock'] = round($altRef['stock'] - 1, 2);
            $altAfter = $altRef['stock'];
            $altCost = $altRef['cost'];
            unset($altRef);

            $retRows[] = [
                'team_id' => $this->tid,
                'pos_sale_id' => $s['id'],
                'return_type' => 'exchange',
                'refund_method' => 'cash',
                'returned_amount' => $retValue,
                'exchange_amount' => $exValue,
                'price_difference' => $diff,
                'refunded_to_customer' => $diff < 0 ? abs($diff) : 0,
                'receivable_reduction_amount' => 0,
                'charged_to_customer' => $diff > 0 ? $diff : 0,
                'credit_note_amount' => 0,
                'status' => 'completed',
                'notes' => 'استبدال صنف بآخر حسب رغبة الزبون',
                'processed_by' => $this->pick($this->staff),
                'created_at' => $this->fmt($date), 'updated_at' => $this->fmt($date),
                '_date' => $date, '_tkey' => null, '_sale' => $sk, '_line' => $li,
                '_qty' => 1, '_damaged' => false, '_cost' => $this->products[$it['product']]['cost'],
                '_alt' => $alt, '_altCost' => $altCost,
                '_inType' => StockMovementType::EXCHANGE_IN->value,
                '_retBefore' => $retBefore, '_retAfter' => $retAfter,
                '_woBefore' => null, '_woAfter' => null,
                '_altBefore' => $altBefore, '_altAfter' => $altAfter,
            ];
            unset($it, $s);
            $doneEx++;
        }

        // Number in date order, insert, then children + journals.
        usort($retRows, fn ($a, $b) => $a['_date'] <=> $b['_date']);
        $retNo = $this->maxReturnNumber();
        foreach ($retRows as &$r) {
            $retNo++;
            $r['return_number'] = 'RTN-'.str_pad((string) $retNo, 6, '0', STR_PAD_LEFT);
        }
        unset($r);
        $clean = array_map(fn ($r) => array_diff_key($r, array_flip(['_date', '_tkey', '_sale', '_line', '_qty', '_damaged', '_cost', '_alt', '_altCost', '_inType', '_retBefore', '_retAfter', '_woBefore', '_woAfter', '_altBefore', '_altAfter'])), $retRows);
        $retIds = $this->chunkInsertIds('pos_sale_returns', $clean);

        $riRows = [];
        $exRows = [];
        foreach ($retRows as $n => $r) {
            $rid = $retIds[$n];
            $s = $saleMap[$r['_sale']];
            $it = $this->saleItems[$r['_sale']][$r['_line']];
            $voided = $r['status'] === 'voided';

            $riRows[] = [
                'pos_sale_return_id' => $rid,
                'pos_sale_item_id' => $it['id'],
                'merchant_product_id' => $it['product'],
                'product_name' => $this->products[$it['product']]['name'],
                'quantity_returned' => $r['_qty'],
                'unit_price' => $it['price'],
                'total_price' => $r['returned_amount'],
                'unit_cost' => $r['_cost'],
                'return_reason' => $this->pick(['defective', 'changed_mind', 'wrong_item', 'other']),
                'item_condition' => $r['_damaged'] ? 'damaged' : 'resellable',
                'created_at' => $r['created_at'], 'updated_at' => $r['updated_at'],
            ];

            if ($r['return_type'] === 'exchange') {
                $altP = $this->products[$r['_alt']];
                $exRows[] = [
                    'pos_sale_return_id' => $rid,
                    'merchant_product_id' => $r['_alt'],
                    'product_name' => $altP['name'],
                    'quantity' => 1,
                    'unit_price' => $altP['price'],
                    'total_price' => $r['exchange_amount'],
                    'unit_cost' => $r['_altCost'],
                    'created_at' => $r['created_at'], 'updated_at' => $r['updated_at'],
                ];
            }

            if ($voided) {
                continue; // voided = document only, no stock/financial effect
            }

            // Ledger effects were applied at pick time; emit movements + journals.
            $this->movements[] = $this->movement($it['product'], StockMovementType::from($r['_inType']), $r['_qty'], $r['_cost'], $r['_retBefore'], $r['_retAfter'], 'App\Models\PosSaleReturn', $rid, $r['_damaged'] ? 'إرجاع تالف' : 'إرجاع سليم', $r['_date']);
            if ($r['_damaged']) {
                $this->movements[] = $this->movement($it['product'], StockMovementType::WRITE_OFF, $r['_qty'], $r['_cost'], $r['_woBefore'], $r['_woAfter'], 'App\Models\PosSaleReturn', $rid, 'تلف عند الإرجاع', $r['_date']);
            }

            if ($r['return_type'] === 'exchange') {
                $this->movements[] = $this->movement($r['_alt'], StockMovementType::EXCHANGE_OUT, 1, $r['_altCost'], $r['_altBefore'], $r['_altAfter'], 'App\Models\PosSaleReturn', $rid, null, $r['_date']);
                $this->postExchangeJournals($r, $s, $rid, $r['_altCost']);
            } else {
                $this->postReturnJournals($r, $s, $rid);
            }
        }

        $this->chunkInsert('pos_sale_return_items', $riRows);
        $this->chunkInsert('pos_exchange_items', $exRows);
        $this->command->info('returns: '.count($retIds).' ('.count($exRows).' exchanges)');
    }

    // ═══════════ Journal builders (mirror services) ═══════════

    protected function postReturnJournals(array $r, array $s, int $rid): void
    {
        $tkey = $this->addEntry($r['_date'], 'مرتجع مبيعات '.$r['return_number'], 'App\Models\PosSaleReturn', $rid);
        $this->lines[] = $this->line($tkey, $this->codeMap[ChartAccountCodes::SALES_REVENUE], $r['returned_amount'], 0, 'عكس إيراد — مرتجع', null, null, $r['_date']);
        if (($r['refunded_to_customer'] ?? 0) > 0) {
            $this->lines[] = $this->line($tkey, $this->cashLeaf($s['method'], $s['pay']), 0, $r['refunded_to_customer'], 'استرداد للعميل', null, null, $r['_date']);
        }
        if ($r['refund_method'] === RefundMethod::CREDIT_NOTE->value) {
            $this->lines[] = $this->line($tkey, $this->codeMap[ChartAccountCodes::CUSTOMER_PREPAID], 0, $r['returned_amount'], 'رصيد دائن للعميل', 'App\Models\MerchantCustomer', $s['customer'], $r['_date']);
        } elseif (($r['receivable_reduction_amount'] ?? 0) > 0) {
            $this->lines[] = $this->line($tkey, $this->customerLeaf($s['customer']), 0, $r['receivable_reduction_amount'], 'تخفيض ذمم', 'App\Models\MerchantCustomer', $s['customer'], $r['_date']);
        }

        $resellCost = $r['_damaged'] ? 0 : round($r['_qty'] * $r['_cost'], 2);
        if ($resellCost > 0) {
            $t2 = $this->addEntry($r['_date'], 'إرجاع مخزون — '.$r['return_number'], 'App\Models\PosSaleReturn', $rid);
            $this->lines[] = $this->line($t2, $this->codeMap[ChartAccountCodes::INVENTORY], $resellCost, 0, 'إرجاع مخزون سليم', null, null, $r['_date']);
            $this->lines[] = $this->line($t2, $this->codeMap[ChartAccountCodes::COGS], 0, $resellCost, 'عكس تكلفة سليم', null, null, $r['_date']);
        }
        $dmgCost = $r['_damaged'] ? round($r['_qty'] * $r['_cost'], 2) : 0;
        if ($dmgCost > 0) {
            $t3 = $this->addEntry($r['_date'], 'تلف بضاعة مرتجعة — '.$r['return_number'], 'App\Models\PosSaleReturn', $rid);
            $this->lines[] = $this->line($t3, $this->codeMap[ChartAccountCodes::INVENTORY_VARIANCE], $dmgCost, 0, 'خسائر تلف بضاعة مرتجعة', null, null, $r['_date']);
            $this->lines[] = $this->line($t3, $this->codeMap[ChartAccountCodes::COGS], 0, $dmgCost, 'عكس تكلفة التالف', null, null, $r['_date']);
        }
    }

    protected function postExchangeJournals(array $r, array $s, int $rid, float $altCost): void
    {
        $tkey = $this->addEntry($r['_date'], 'استبدال '.$r['return_number'], 'App\Models\PosSaleReturn', $rid);
        $this->lines[] = $this->line($tkey, $this->codeMap[ChartAccountCodes::SALES_REVENUE], $r['returned_amount'], 0, 'عكس إيراد مُبدَّل', null, null, $r['_date']);
        if ($r['price_difference'] > 0) {
            $this->lines[] = $this->line($tkey, $this->cashLeaf($s['method'], $s['pay']), $r['price_difference'], 0, 'فرق سعر — استبدال', null, null, $r['_date']);
        }
        $this->lines[] = $this->line($tkey, $this->codeMap[ChartAccountCodes::SALES_REVENUE], 0, $r['exchange_amount'], 'إيراد بضاعة الاستبدال', null, null, $r['_date']);
        if ($r['price_difference'] < 0) {
            $this->lines[] = $this->line($tkey, $this->cashLeaf($s['method'], $s['pay']), 0, abs($r['price_difference']), 'استرداد فرق نقدي', null, null, $r['_date']);
        }

        $retCost = round($r['_qty'] * $r['_cost'], 2);
        $exCost = round($altCost, 2);
        $t2 = $this->addEntry($r['_date'], 'تكلفة استبدال — '.$r['return_number'], 'App\Models\PosSaleReturn', $rid);
        if ($retCost > 0) {
            $this->lines[] = $this->line($t2, $this->codeMap[ChartAccountCodes::INVENTORY], $retCost, 0, 'إرجاع مخزون مُبدَّل', null, null, $r['_date']);
            $this->lines[] = $this->line($t2, $this->codeMap[ChartAccountCodes::COGS], 0, $retCost, 'عكس تكلفة مُبدَّلة', null, null, $r['_date']);
        }
        if ($exCost > 0) {
            $this->lines[] = $this->line($t2, $this->codeMap[ChartAccountCodes::COGS], $exCost, 0, 'تكلفة بضاعة الاستبدال', null, null, $r['_date']);
            $this->lines[] = $this->line($t2, $this->codeMap[ChartAccountCodes::INVENTORY], 0, $exCost, 'صرف مخزون الاستبدال', null, null, $r['_date']);
        }
    }

    // ═══════════ Flush: entries in date order, then lines/movements ═══════════

    protected function flushEntries(): void
    {
        if ($this->entries === []) {
            return;
        }
        uasort($this->entries, fn ($a, $b) => $a['_date'] <=> $b['_date']);
        $no = $this->maxEntryNumber();
        $rows = [];
        $map = [];
        foreach ($this->entries as $tkey => $e) {
            $no++;
            $rows[] = array_merge(array_diff_key($e, ['_date' => 1, '_ref' => 1]), [
                'entry_number' => str_pad((string) $no, 7, '0', STR_PAD_LEFT),
            ]);
            $map[$tkey] = null; // filled below in insert order
        }
        $ids = $this->chunkInsertIds('journal_entries', $rows);
        $tkeys = array_keys($this->entries);
        foreach ($tkeys as $n => $tkey) {
            $map[$tkey] = $ids[$n];
        }

        foreach ($this->lines as &$l) {
            $l['journal_entry_id'] = $map[$l['tkey']];
            unset($l['tkey']);
        }
        unset($l);
        $this->chunkInsert('journal_lines', $this->lines);

        $this->chunkInsert('stock_movements', $this->movements);
        $this->command->info('journals: '.count($ids).' entries / '.count($this->lines).' lines / '.count($this->movements).' movements');
    }

    protected function flushFinalBalances(): void
    {
        $pMap = [];
        foreach ($this->products as $id => $p) {
            $pMap[$id] = ['stock_quantity' => round($p['stock'], 2), 'cost' => round($p['cost'], 2)];
        }
        $this->bulkUpdateMany('merchant_products', $pMap);

        $cMap = [];
        foreach ($this->customers as $id => $c) {
            $cMap[$id] = ['balance' => round($c['balance'], 2), 'credit_balance' => round($c['credit'], 2)];
        }
        $this->bulkUpdateMany('merchant_customers', $cMap);

        $sMap = [];
        foreach ($this->suppliers as $id => $s) {
            $sMap[$id] = ['balance' => round($s['balance'], 2)];
        }
        $this->bulkUpdateMany('suppliers', $sMap);
    }

    // ═══════════ Small helpers ═══════════

    protected function addEntry(\Carbon\Carbon $date, string $desc, string $refType, ?int $refId): int
    {
        $tkey = ++$this->entrySeq;
        $d = $this->fmt($date);
        $this->entries[$tkey] = [
            'team_id' => $this->tid,
            'entry_date' => substr($d, 0, 10),
            'description' => $desc,
            'status' => 'posted',
            'reference_type' => $refType,
            'reference_id' => $refId,
            'created_by' => $this->ownerId,
            'posted_at' => $d,
            'created_at' => $d, 'updated_at' => $d,
            '_date' => $date,
        ];

        return $tkey;
    }

    protected function line(int $tkey, int $accountId, float $debit, float $credit, ?string $desc, ?string $subType, ?int $subId, \Carbon\Carbon $date): array
    {
        $d = $this->fmt($date);

        return [
            'tkey' => $tkey, 'account_id' => $accountId,
            'debit_amount' => round($debit, 2), 'credit_amount' => round($credit, 2),
            'description' => $desc, 'subledger_type' => $subType, 'subledger_id' => $subId,
            'created_at' => $d, 'updated_at' => $d,
        ];
    }

    protected function movement(int $pid, StockMovementType $type, float $qty, float $unitCost, float $before, float $after, ?string $refType, ?int $refId, ?string $notes, \Carbon\Carbon $date): array
    {
        $d = $this->fmt($date);

        return [
            'team_id' => $this->tid, 'merchant_product_id' => $pid,
            'movement_type' => $type->value, 'direction' => $type->direction(),
            'quantity' => round($qty, 2), 'unit_cost' => round($unitCost, 2),
            'total_cost' => round($qty * $unitCost, 2),
            'quantity_before' => round($before, 2), 'quantity_after' => round($after, 2),
            'reference_type' => $refType, 'reference_id' => $refId,
            'journal_entry_id' => null, 'notes' => $notes,
            'created_by' => $this->ownerId,
            'created_at' => $d, 'updated_at' => $d,
        ];
    }

    protected function ensureStock(int $pid, float $needed, \Carbon\Carbon $date): void
    {
        $p = &$this->products[$pid];
        if ($p['stock'] >= $needed) {
            return;
        }
        $qty = (float) (ceil($needed * 8) + 60);
        $unitCost = $p['cost'];
        $newCost = $p['stock'] + $qty > 0
            ? round(($p['stock'] * $p['cost'] + $qty * $unitCost) / ($p['stock'] + $qty), 4)
            : $p['cost'];
        $before = $p['stock'];
        $p['stock'] += $qty;
        $p['cost'] = $newCost;
        $total = round($qty * $unitCost, 2);

        $tkey = $this->addEntry($date, 'توريد سريع – '.$p['name'], 'App\Models\MerchantProduct', $pid);
        $this->lines[] = $this->line($tkey, $this->codeMap[ChartAccountCodes::INVENTORY], $total, 0, 'توريد سريع', null, null, $date);
        $this->lines[] = $this->line($tkey, $this->codeMap[ChartAccountCodes::CASH_MAIN], 0, $total, 'سداد نقدي سريع', null, null, $date);
        $this->movements[] = $this->movement($pid, StockMovementType::PURCHASE, $qty, $unitCost, $before, $p['stock'], null, null, 'توريد سريع قبل البيع', $date);
    }

    /** @return array{string,int|null,string|null} [method, payId, reference] */
    protected function paymentChoice(): array
    {
        $roll = mt_rand(1, 100);
        $method = $roll <= 60 ? 'cash' : ($roll <= 82 ? 'bank_transfer' : 'card');
        $payId = null;
        $ref = null;
        if ($method !== 'cash') {
            $cands = array_values(array_filter($this->payAccts, fn ($a) => $method === 'card' ? $a['type'] === 'card' : $a['type'] === 'bank'));
            $chosen = $cands !== [] ? $this->pick($cands) : $this->pick($this->payAccts);
            $payId = $chosen['id'];
            $prefix = $method === 'card' ? 'POS-' : ($this->chance(60) ? 'INSTAPAY-' : 'TRX-');
            $ref = $prefix.str_pad((string) mt_rand(1, 999999), 6, '0', STR_PAD_LEFT);
        }

        return [$method, $payId, $ref];
    }

    protected function cashLeaf(?string $method, ?int $payId): int
    {
        if ($payId) {
            $code = '122'.str_pad((string) $payId, 4, '0', STR_PAD_LEFT);
            if (isset($this->codeMap[$code])) {
                return $this->codeMap[$code];
            }
        }
        if ($method === 'bank_transfer' || $method === 'card') {
            foreach ($this->payAccts as $a) {
                if ($a['type'] === ($method === 'card' ? 'card' : 'bank')) {
                    $code = '122'.str_pad((string) $a['id'], 4, '0', STR_PAD_LEFT);
                    if (isset($this->codeMap[$code])) {
                        return $this->codeMap[$code];
                    }
                }
            }
        }

        return $this->codeMap[ChartAccountCodes::CASH_MAIN];
    }

    protected function customerLeaf(?int $cid): int
    {
        return $this->codeMap['1241'.str_pad((string) $cid, 4, '0', STR_PAD_LEFT)]
            ?? $this->codeMap[ChartAccountCodes::CUSTOMERS_PARENT];
    }

    /** @param array<int,array> $pool id => row with $wkey */
    protected function weightedIds(array $pool, string $wkey, bool $activeOnly): array
    {
        $bag = [];
        foreach ($pool as $id => $row) {
            if ($activeOnly && ! $row['active']) {
                continue;
            }
            $n = max(1, (int) $row[$wkey]);
            for ($i = 0; $i < $n; $i += 10) {
                $bag[] = $id;
            }
        }

        return $bag !== [] ? $bag : array_keys($pool);
    }

    protected function activeCustomer(array $cids): ?int
    {
        for ($i = 0; $i < 10; $i++) {
            $cid = $this->pick($cids);
            if (isset($this->customers[$cid]) && $this->customers[$cid]['active']) {
                return $cid;
            }
        }

        return null;
    }

    protected function activeSupplierId(): ?int
    {
        $ids = array_keys(array_filter($this->suppliers, fn ($s) => $s['active']));

        return $ids === [] ? null : $this->pick($ids);
    }

    /** Cap return value per settlement rules. */
    protected function capReturnValue(array $s, string $method, float $value): float
    {
        $remainingMerch = max(0, $s['total'] - $s['returnedMerch']);
        $value = min($value, $remainingMerch);
        if ($method === RefundMethod::CASH->value) {
            $value = min($value, max(0, $s['paid'] - $s['cashRefunded']));
        } elseif ($method === RefundMethod::REDUCE_RECEIVABLE->value) {
            $remainingRecv = max(0, $s['credit'] - $s['recvReduced']);
            $bal = $s['customer'] ? $this->customers[$s['customer']]['balance'] : 0;
            $value = min($value, $remainingRecv, max(0, $bal));
        } elseif ($method === RefundMethod::SPLIT_SETTLEMENT->value) {
            $remainingCash = max(0, $s['paid'] - $s['cashRefunded']);
            $remainingRecv = max(0, $s['credit'] - $s['recvReduced']);
            $value = min($value, $remainingCash + $remainingRecv);
        } elseif ($method === RefundMethod::CREDIT_NOTE->value) {
            $remainingCash = $s['type'] === SalePaymentType::CASH->value
                ? max(0, $s['paid'] - $s['returnedMerch'])
                : max(0, $s['paid'] - $s['cashRefunded']);
            $value = min($value, $remainingCash);
        }

        return round(max(0, $value), 2);
    }

    /**
     * Fit a SPLIT_SETTLEMENT return qty whose service allocation covers the
     * value exactly. Returns [qty, value, receivable, cash] or zeros.
     */
    protected function fitSplitQty(array $s, array $it, float $maxQty, float $value): array
    {
        $unit = $this->products[$it['product']]['unit'] ?? null;
        $step = in_array($unit, ['كيلو', 'كيلو غرام'], true) ? 0.5 : 1.0;
        $qty = floor(min($maxQty, $value / $it['price']) * 100) / 100;
        for ($tries = 0; $tries < 8 && $qty > 0; $tries++) {
            $v = round($qty * $it['price'], 2);
            if ($v > 0) {
                $alloc = $this->allocateSplit($s, $v);
                if ($alloc !== null) {
                    return [$qty, $v, $alloc[0], $alloc[1]];
                }
            }
            $qty = round($qty - $step, 2);
        }

        return [0, 0.0, 0.0, 0.0];
    }

    /**
     * Replicate PosSaleReturnSettlementService::allocatePartialReturn exactly.
     * Returns [receivable, cash] or null when the value cannot be allocated.
     */
    protected function allocateSplit(array $s, float $returned): ?array
    {
        $remainingCash = max(0, $s['paid'] - $s['cashRefunded']);
        $remainingRecv = max(0, $s['credit'] - $s['recvReduced']);
        if ($returned > $remainingCash + $remainingRecv + 0.009) {
            return null;
        }
        $netTotal = $s['total'] - $s['applied'];
        if ($netTotal <= 0) {
            return [0.0, $returned];
        }
        $creditPart = round($returned * ($s['credit'] / $netTotal), 2);
        $cashPart = round($returned - $creditPart, 2);
        $creditPart = min($creditPart, $remainingRecv);
        $cashPart = min($cashPart, $remainingCash);
        $unallocated = round($returned - $creditPart - $cashPart, 2);
        if ($unallocated > 0) {
            $extra = min($unallocated, $remainingRecv - $creditPart);
            $creditPart = round($creditPart + $extra, 2);
            $unallocated = round($unallocated - $extra, 2);
        }
        if ($unallocated > 0) {
            $cashPart = round($cashPart + min($unallocated, $remainingCash - $cashPart), 2);
        }
        $bal = $s['customer'] ? $this->customers[$s['customer']]['balance'] : 0.0;
        if ($creditPart > $bal + 0.009) {
            $excess = round($creditPart - $bal, 2);
            $creditPart = max(0, $bal);
            $cashPart = min($remainingCash, round($cashPart + $excess, 2));
        }
        if (abs(($creditPart + $cashPart) - $returned) > 0.02) {
            return null;
        }

        return [round($creditPart, 2), round($cashPart, 2)];
    }

    protected function maxEntryNumber(): int
    {
        $max = DB::table('journal_entries')->where('team_id', $this->tid)->max('entry_number');

        return $max ? (int) $max : 0;
    }

    protected function maxSaleNumber(): int
    {
        $max = DB::table('pos_sales')->where('team_id', $this->tid)->max('sale_number');

        return $max ? (int) $max : 0;
    }

    protected function maxReturnNumber(): int
    {
        $max = (int) DB::table('pos_sale_returns')->where('team_id', $this->tid)->max(DB::raw('CAST(SUBSTRING(return_number, 5) AS UNSIGNED)'));

        return $max;
    }

    protected function resolveEntryRef(int $tkey, string $type, int $realId): void
    {
        if (isset($this->entries[$tkey])) {
            $this->entries[$tkey]['reference_type'] = $type;
            $this->entries[$tkey]['reference_id'] = $realId;
        }
    }
}

