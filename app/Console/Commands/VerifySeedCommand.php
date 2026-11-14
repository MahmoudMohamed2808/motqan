<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| php artisan arvil:verify-seed
| Row counts per table + integrity checks: orphan FKs, duplicate unique
| keys, phone formats, balanced journals, reconciled totals.
*/
class VerifySeedCommand extends Command
{
    protected $signature = 'arvil:verify-seed';

    protected $description = 'Verify Arvil seeded data: counts, orphans, duplicates, phones, journals, totals';

    protected int $failures = 0;

    public function handle(): int
    {
        $this->info('Arvil seed verification (scale: '.config('seeding.scale').')');
        $this->counts();
        $this->orphans();
        $this->duplicates();
        $this->phones();
        $this->journals();
        $this->money();

        if ($this->failures > 0) {
            $this->error("FAILED: {$this->failures} check(s) failed.");

            return 1;
        }
        $this->info('ALL CHECKS PASSED.');

        return 0;
    }

    protected function counts(): void
    {
        $tables = [
            'users', 'teams', 'team_user', 'accounts', 'journal_entries', 'journal_lines',
            'merchant_products', 'merchant_customers', 'merchant_payment_accounts',
            'merchant_customer_payments', 'merchant_customer_financial_transfers',
            'merchant_customer_statement_shares', 'pos_sales', 'pos_sale_items',
            'pos_sale_returns', 'pos_sale_return_items', 'pos_exchange_items',
            'stock_movements', 'inventory_counts', 'inventory_count_items',
            'fiscal_year_closings', 'suppliers', 'distributors',
            'budgets', 'budget_categories', 'budget_alerts', 'merchant_categories',
            'user_merchants', 'user_merchant_wallets', 'user_merchant_products',
            'user_merchant_orders', 'user_merchant_order_items',
            'user_merchant_account_statements', 'user_merchant_payment_transactions',
            'user_merchant_account_entries', 'system_feedbacks', 'notifications',
        ];
        $rows = [];
        foreach ($tables as $t) {
            $rows[] = [$t, Schema::hasTable($t) ? number_format(DB::table($t)->count()) : 'MISSING'];
        }
        $this->table(['table', 'rows'], $rows);
    }

    protected function check(string $label, int $badCount): void
    {
        if ($badCount > 0) {
            $this->failures++;
            $this->error("FAIL {$label}: {$badCount}");
        } else {
            $this->info("OK   {$label}");
        }
    }

    protected function orphans(): void
    {
        $this->info('— foreign-key orphans —');
        $checks = [
            ['sale items → sales', 'pos_sale_items', 'pos_sale_id', 'pos_sales', 'id'],
            ['sale items → products', 'pos_sale_items', 'merchant_product_id', 'merchant_products', 'id', true],
            ['journal lines → entries', 'journal_lines', 'journal_entry_id', 'journal_entries', 'id'],
            ['journal lines → accounts', 'journal_lines', 'account_id', 'accounts', 'id'],
            ['movements → products', 'stock_movements', 'merchant_product_id', 'merchant_products', 'id'],
            ['returns → sales', 'pos_sale_returns', 'pos_sale_id', 'pos_sales', 'id'],
            ['return items → returns', 'pos_sale_return_items', 'pos_sale_return_id', 'pos_sale_returns', 'id'],
            ['exchange items → returns', 'pos_exchange_items', 'pos_sale_return_id', 'pos_sale_returns', 'id'],
            ['customer payments → customers', 'merchant_customer_payments', 'merchant_customer_id', 'merchant_customers', 'id'],
            ['transfers → customers', 'merchant_customer_financial_transfers', 'merchant_customer_id', 'merchant_customers', 'id'],
            ['transfers → payments', 'merchant_customer_financial_transfers', 'merchant_customer_payment_id', 'merchant_customer_payments', 'id', true],
            ['shares → customers', 'merchant_customer_statement_shares', 'merchant_customer_id', 'merchant_customers', 'id'],
            ['count items → counts', 'inventory_count_items', 'inventory_count_id', 'inventory_counts', 'id'],
            ['alerts → budgets', 'budget_alerts', 'budget_id', 'budgets', 'id', true],
            ['um orders → merchants', 'user_merchant_orders', 'user_merchant_id', 'user_merchants', 'id'],
            ['um order items → orders', 'user_merchant_order_items', 'user_merchant_order_id', 'user_merchant_orders', 'id'],
            ['um wallets → merchants', 'user_merchant_wallets', 'user_merchant_id', 'user_merchants', 'id'],
            ['um payments → wallets', 'user_merchant_payment_transactions', 'user_merchant_wallet_id', 'user_merchant_wallets', 'id'],
            ['notifications → users', 'notifications', 'notifiable_id', 'users', 'id'],
            ['accounts → teams', 'accounts', 'team_id', 'teams', 'id'],
            ['sales → teams', 'pos_sales', 'team_id', 'teams', 'id'],
            ['distributors → suppliers', 'distributors', 'supplier_id', 'suppliers', 'id'],
        ];
        foreach ($checks as $check) {
            [$label, $child, $fk, $parent, $pk] = $check;
            $nullable = $check[5] ?? false;
            $q = DB::table($child.' as c')->leftJoin($parent.' as p', 'p.'.$pk, '=', 'c.'.$fk)
                ->whereNull('p.'.$pk);
            if ($nullable) {
                $q->whereNotNull('c.'.$fk);
            }
            $this->check($label, (int) $q->count());
        }
    }

    protected function duplicates(): void
    {
        $this->info('— duplicate unique keys —');
        $this->check('users.email', (int) DB::selectOne('SELECT COUNT(*) - COUNT(DISTINCT email) AS d FROM users')->d);
        $this->check('teams.slug', (int) DB::selectOne('SELECT COUNT(*) - COUNT(DISTINCT slug) AS d FROM teams')->d);
        $this->check('pos_sales (team,sale_number)', (int) DB::selectOne('SELECT COUNT(*) AS d FROM (SELECT team_id, sale_number FROM pos_sales GROUP BY 1,2 HAVING COUNT(*) > 1) x')->d);
        $this->check('journal_entries (team,entry_number)', (int) DB::selectOne('SELECT COUNT(*) AS d FROM (SELECT team_id, entry_number FROM journal_entries GROUP BY 1,2 HAVING COUNT(*) > 1) x')->d);
        $this->check('pos_sale_returns (team,return_number)', (int) DB::selectOne('SELECT COUNT(*) AS d FROM (SELECT team_id, return_number FROM pos_sale_returns GROUP BY 1,2 HAVING COUNT(*) > 1) x')->d);
        $this->check('inventory_counts (team,count_number)', (int) DB::selectOne('SELECT COUNT(*) AS d FROM (SELECT team_id, count_number FROM inventory_counts GROUP BY 1,2 HAVING COUNT(*) > 1) x')->d);
        $this->check('um payment transaction_number', (int) DB::selectOne('SELECT COUNT(*) AS d FROM (SELECT transaction_number FROM user_merchant_payment_transactions GROUP BY 1 HAVING COUNT(*) > 1) x')->d);
        $this->check('statement shares uuid', (int) DB::selectOne('SELECT COUNT(*) AS d FROM (SELECT uuid FROM merchant_customer_statement_shares GROUP BY 1 HAVING COUNT(*) > 1) x')->d);
        $this->check('accounts (team,code)', (int) DB::selectOne('SELECT COUNT(*) AS d FROM (SELECT team_id, code FROM accounts GROUP BY 1,2 HAVING COUNT(*) > 1) x')->d);
        $this->check('user_merchants (email,team)', (int) DB::selectOne('SELECT COUNT(*) AS d FROM (SELECT email, team_id FROM user_merchants GROUP BY 1,2 HAVING COUNT(*) > 1) x')->d);
    }

    protected function phones(): void
    {
        $this->info('— phone formats (^(\\+20|0)(10|11|12|15)\\d{8}$) —');
        $rx = '^([+]20|0)(10|11|12|15)[0-9]{8}$';
        foreach (['users' => 'phone', 'merchant_customers' => 'phone', 'suppliers' => 'phone', 'distributors' => 'phone'] as $table => $col) {
            $bad = (int) DB::table($table)->whereNotNull($col)->where($col, '!=', '')
                ->whereRaw("`{$col}` NOT REGEXP '{$rx}'")->count();
            $this->check("{$table}.{$col}", $bad);
        }
    }

    protected function journals(): void
    {
        $this->info('— journal balance —');
        $unbalanced = (int) DB::selectOne('SELECT COUNT(*) AS d FROM (SELECT journal_entry_id FROM journal_lines GROUP BY journal_entry_id HAVING ROUND(SUM(debit_amount),2) != ROUND(SUM(credit_amount),2)) x')->d;
        $this->check('unbalanced journal entries', $unbalanced);

        $zeroSum = (int) DB::selectOne('SELECT COUNT(*) AS d FROM (SELECT journal_entry_id FROM journal_lines GROUP BY journal_entry_id HAVING ROUND(SUM(debit_amount),2) <= 0) x')->d;
        $this->check('zero-total journal entries', $zeroSum);

        $nonLeaf = (int) DB::selectOne(
            'SELECT COUNT(DISTINCT jl.journal_entry_id) AS d FROM journal_lines jl JOIN accounts a ON a.id = jl.account_id WHERE (a._rgt - a._lft) != 1'
        )->d;
        $this->check('entries posted to non-leaf accounts', $nonLeaf);
    }

    protected function money(): void
    {
        $this->info('— money reconciliation —');
        $badSales = (int) DB::selectOne('SELECT COUNT(*) AS d FROM pos_sales s WHERE ROUND(s.total_amount,2) != ROUND((SELECT COALESCE(SUM(total),0) FROM pos_sale_items i WHERE i.pos_sale_id = s.id),2)')->d;
        $this->check('sales total != items sum', $badSales);

        $badPay = (int) DB::selectOne('SELECT COUNT(*) AS d FROM merchant_customer_payments WHERE ROUND(amount,2) != ROUND(applied_to_balance + surplus_to_credit,2)')->d;
        $this->check('payments amount != applied+surplus', $badPay);

        $this->check('negative stock', DB::table('merchant_products')->where('stock_quantity', '<', 0)->count());
        $this->check('negative customer balance', DB::table('merchant_customers')->where('balance', '<', 0)->count());
        $this->check('negative customer prepaid', DB::table('merchant_customers')->where('credit_balance', '<', 0)->count());
        $this->check('negative um merchant balance', DB::table('user_merchants')->where('balance', '<', 0)->count());

        $badBudgets = (int) DB::selectOne('SELECT COUNT(*) AS d FROM budgets WHERE ROUND(remaining_amount,2) != ROUND(total_limit - spent_amount,2)')->d;
        $this->check('budgets remaining != limit-spent', $badBudgets);

        $badCounts = (int) DB::selectOne('SELECT COUNT(*) AS d FROM inventory_count_items WHERE counted_quantity IS NOT NULL AND ROUND(variance_quantity,2) != ROUND(counted_quantity - book_quantity,2)')->d;
        $this->check('count variance != counted-book', $badCounts);

        $badUmOrders = (int) DB::selectOne('SELECT COUNT(*) AS d FROM user_merchant_orders o WHERE ROUND(o.total_price,2) != ROUND((SELECT COALESCE(SUM(total_price),0) FROM user_merchant_order_items i WHERE i.user_merchant_order_id = o.id),2)')->d;
        $this->check('um orders total != items sum', $badUmOrders);
    }
}
